<?php

namespace App\Http\Controllers;

use App\Models\{Payment, PaymentTransaction};
use App\Services\{Payments, StripeGateway};
use Illuminate\Http\Request;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $r, StripeGateway $stripe, Payments $payments)
    {
        try { $e = $stripe->event($r->getContent(), (string) $r->header('Stripe-Signature')); }
        catch (\Throwable) { return response()->json(['error' => 'Invalid signature'], 400); }
        $x = $e->data->object->toArray();
        switch ($e->type) {
            case 'checkout.session.completed': case 'checkout.session.async_payment_succeeded': $payments->complete($x, $e->id); break;
            case 'checkout.session.expired': case 'checkout.session.async_payment_failed':
                if ($p = Payment::with('order')->where('session_id', $x['id'])->first()) $payments->abandon($p->order, 'Payment was not completed');
                break;
            case 'charge.refunded': // covers refunds made in the Stripe dashboard
                if (($p = Payment::with('order')->where('intent_id', $x['payment_intent'])->first()) && $x['amount_refunded'] > $p->refunded_cents) {
                    PaymentTransaction::firstOrCreate(['provider_ref' => $e->id], ['payment_id' => $p->id, 'type' => 'refund', 'amount_cents' => $p->refunded_cents - $x['amount_refunded']]);
                    $s = $x['amount_refunded'] >= $p->amount_cents ? 'refunded' : 'partially_refunded'; $p->update(['refunded_cents' => $x['amount_refunded'], 'status' => $s]); $p->order->update(['payment_status' => $s]);
                }
        }
        return ['received' => true];
    }
}
