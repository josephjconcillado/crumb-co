<?php

namespace App\Services;

use App\Models\{AuditLog, Order, Payment, PaymentTransaction};
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Validation\ValidationException;

class Payments
{
    public function __construct(private StripeGateway $stripe, private OrderFlow $flow) {}

    public function start(Order $o): string
    {
        $s = $this->stripe->createSession($o->loadMissing('items'));
        $o->payment->update(['session_id' => $s['id']]);
        return $s['url'];
    }

    /** Marks an order paid from a verified Stripe session. Runs once however often Stripe repeats itself. */
    public function complete(array $s, string $ref): void
    {
        if (($s['payment_status'] ?? '') !== 'paid') return;
        $p = Payment::with('order')->where('session_id', $s['id'])->first();
        if (! $p) { Log::error('Stripe session without an order', ['session' => $s['id']]); return; }
        if ((int) $s['amount_total'] !== $p->amount_cents) { Log::critical('Stripe amount mismatch', ['order' => $p->order->number]); $this->flow->alertAdmins('payment_problem', 'Payment amount does not match', $p->order->number, '/admin/orders/'.$p->order_id, true); return; }
        $first = DB::transaction(function () use ($p, $s, $ref) {
            $p = Payment::lockForUpdate()->find($p->id);
            if ($p->paid_at) return false;
            $p->update(['status' => 'paid', 'intent_id' => $s['payment_intent'], 'paid_at' => now()]);
            PaymentTransaction::firstOrCreate(['provider_ref' => $ref], ['payment_id' => $p->id, 'type' => 'charge', 'amount_cents' => $p->amount_cents]);
            return true;
        });
        if (! $first) return;
        $o = $p->order->fresh();
        if ($o->status === 'cancelled') {      // paid after the hold ran out: give the money back
            $this->refund($o, $p->amount_cents, 'Paid after the order expired');
            $this->flow->alertAdmins('payment_problem', 'Late payment refunded', $o->number, '/admin/orders/'.$o->id, true);
            return;
        }
        $this->flow->confirm($o);
        $this->flow->alertAdmins('payment_received', 'Payment received', "{$o->number}, $".number_format($p->amount_cents / 100, 2), '/admin/orders/'.$o->id);
    }

    /** Asks Stripe directly, for when the customer returns before the webhook arrives. */
    public function sync(Order $o): void
    {
        if ($o->status !== 'pending_payment' || ! $o->payment?->session_id) return;
        try { $this->complete($this->stripe->session($o->payment->session_id), 'sync:'.$o->payment->session_id); } catch (\Throwable $e) { Log::warning('Stripe sync failed', ['error' => $e->getMessage()]); }
    }

    /** Ends an unpaid order. Returns false if the customer had in fact paid. */
    public function abandon(Order $o, string $reason): bool
    {
        if ($o->status !== 'pending_payment') return false;
        if ($id = $o->payment?->session_id) {
            try { $this->stripe->expire($id); } catch (\Throwable) { $this->sync($o); if ($o->refresh()->status !== 'pending_payment') return false; }
        }
        $this->flow->cancel($o, $reason); $o->payment?->update(['status' => 'expired']); $o->update(['payment_status' => 'expired']);
        return true;
    }

    public function refund(Order $o, int $cents, string $reason): void
    {
        DB::transaction(function () use ($o, $cents, $reason) {
            $p = Payment::where('order_id', $o->id)->lockForUpdate()->first();
            if (! $p?->paid_at || $cents < 1 || $cents > $p->amount_cents - $p->refunded_cents) throw ValidationException::withMessages(['amount' => 'You can refund up to $'.number_format((($p?->paid_at ? $p->amount_cents : 0) - ($p->refunded_cents ?? 0)) / 100, 2).' on this order.']);
            $ref = $p->provider === 'stripe' ? $this->stripe->refund($p->intent_id, $cents, "refund-{$p->id}-{$p->refunded_cents}-{$cents}") : 'cash-'.$p->id.'-'.($p->refunded_cents + $cents);
            $total = $p->refunded_cents + $cents; $status = $total === $p->amount_cents ? 'refunded' : 'partially_refunded';
            PaymentTransaction::firstOrCreate(['provider_ref' => $ref], ['payment_id' => $p->id, 'type' => 'refund', 'amount_cents' => -$cents, 'payload' => ['reason' => $reason]]);
            $p->update(['refunded_cents' => $total, 'status' => $status]); $o->update(['payment_status' => $status]);
        });
        AuditLog::record('order.refund', $o->number, ['cents' => $cents, 'reason' => $reason]);
        $this->flow->tell($o, 'refunded');
    }
}
