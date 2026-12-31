<?php

namespace Tests\Support;

use App\Models\Order;
use App\Services\StripeGateway;

/** Replaces network calls. Webhook signature checks stay real. */
class FakeStripe extends StripeGateway
{
    public array $sessions = []; public array $refunds = []; public array $expired = []; public bool $down = false;
    public function createSession(Order $o): array { if ($this->down) throw new \RuntimeException('down'); $id = 'cs_'.$o->id; $this->sessions[$id] = ['id' => $id, 'status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => 'pi_'.$o->id, 'amount_total' => $o->total_cents]; return ['id' => $id, 'url' => "https://checkout.stripe.com/$id"]; }
    public function session(string $id): array { return $this->sessions[$id]; }
    public function expire(string $id): void { if ($this->sessions[$id]['payment_status'] === 'paid') throw new \RuntimeException('complete'); $this->expired[] = $id; }
    public function refund(string $intent, int $cents, string $key): string { $this->refunds[] = [$intent, $cents]; return 're_'.count($this->refunds); }
}
