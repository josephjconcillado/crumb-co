<?php

namespace App\Services;

use App\Models\{DeliverySlot, Order};
use Carbon\CarbonImmutable;

/** Business hours and scheduled delivery windows. */
class Schedule
{
    public function __construct(private Settings $settings) {}

    public function asap(int $driveSeconds = 0): ?array
    {
        $now = CarbonImmutable::now(); $h = $this->settings->get('hours')[$now->dayOfWeek] ?? null;
        if (! $h || $now->lt($now->setTimeFromTimeString($h[0])) || $now->gt($now->setTimeFromTimeString($h[1])->subMinutes($this->settings->get('prep_minutes')))) return null;
        $start = $now->addMinutes($this->settings->get('prep_minutes'))->addSeconds($driveSeconds)->startOfMinute();
        return ['start' => $start, 'end' => $start->addMinutes(20)];
    }

    /** Open slots for the next days, with the places left in each. */
    public function slots(int $days = 7): array
    {
        $now = CarbonImmutable::now(); $all = DeliverySlot::where('is_active', true)->orderBy('starts_at')->get()->groupBy('weekday'); $out = [];
        $taken = Order::whereNotNull('delivery_slot_id')->whereNot('status', 'cancelled')->where('window_start', '>=', $now->startOfDay())
            ->selectRaw('delivery_slot_id, date(window_start) as d, count(*) as n')->groupBy('delivery_slot_id', 'd')->get()->mapWithKeys(fn ($r) => ["{$r->delivery_slot_id}:{$r->d}" => $r->n]);
        for ($i = 0; $i < $days; $i++) {
            $day = $now->addDays($i); $rows = [];
            foreach ($all[$day->dayOfWeek] ?? [] as $s) {
                $start = $day->setTimeFromTimeString($s->starts_at); $left = $s->capacity - ($taken["{$s->id}:{$day->toDateString()}"] ?? 0);
                if ($start->lt($now->addMinutes($this->settings->get('prep_minutes'))) || $left < 1) continue;
                $rows[] = ['id' => $s->id, 'start' => $start->toIso8601String(), 'end' => $day->setTimeFromTimeString($s->ends_at)->toIso8601String(), 'left' => $left];
            }
            if ($rows) $out[] = ['date' => $day->toDateString(), 'slots' => $rows];
        }
        return $out;
    }

    public function find(int $slotId, string $date): ?array
    {
        $day = collect($this->slots(14))->firstWhere('date', $date); $s = $day ? collect($day['slots'])->firstWhere('id', $slotId) : null;
        return $s ? ['start' => CarbonImmutable::parse($s['start']), 'end' => CarbonImmutable::parse($s['end']), 'id' => $s['id']] : null;
    }
}
