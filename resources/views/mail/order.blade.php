@php $m = fn ($c) => '$'.number_format($c / 100, 2); @endphp
<!doctype html>
<html><body style="margin:0;background:#F5E8D5;font-family:Helvetica,Arial,sans-serif;color:#35231C">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 12px">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#FFF8EE">
<tr><td style="background:#35231C;color:#FFF8EE;padding:22px 28px;font-family:Georgia,serif;font-size:22px">Crumb &amp; Co.</td></tr>
<tr><td style="padding:30px 28px 8px"><h1 style="font-family:Georgia,serif;font-weight:normal;font-size:30px;line-height:1.15;margin:0 0 10px">{{ $title }}</h1>
<p style="font-size:16px;line-height:1.5;margin:0 0 6px">{{ $body }}</p><p style="font-size:16px;margin:0">Order {{ $order->number }}</p></td></tr>
@if(!in_array($event, ['cancelled', 'refunded']))<tr><td style="padding:16px 28px"><a href="{{ $order->trackingUrl() }}" style="display:inline-block;background:#35231C;color:#FFF8EE;text-decoration:none;padding:14px 24px;font-size:16px;border-radius:4px">Track my order</a></td></tr>@endif
@if($event === 'received')
<tr><td style="padding:8px 28px"><table width="100%" cellpadding="0" cellspacing="0" style="font-size:15px">
@foreach($order->items as $i)<tr><td style="padding:9px 0;border-top:1px solid #E5D3B8">{{ $i->quantity }} x {{ $i->name }}<br><span style="color:#7A5236;font-size:13px">{{ $i->variant_name }}{{ $i->contents->isNotEmpty() ? ': '.$i->contents->map(fn ($c) => "{$c->quantity} {$c->product->name}")->implode(', ') : '' }}</span></td><td align="right" valign="top" style="padding:9px 0;border-top:1px solid #E5D3B8">{{ $m($i->line_total_cents) }}</td></tr>@endforeach
@foreach([['Discount', -$order->discount_cents], ['Points', -$order->points_discount_cents], ['Gift packaging', $order->packaging_cents], ['Delivery', $order->delivery_fee_cents], ['Tax', $order->tax_cents]] as [$l, $v])@if($v)<tr><td style="padding:3px 0">{{ $l }}</td><td align="right">{{ $v < 0 ? '-'.$m(-$v) : $m($v) }}</td></tr>@endif @endforeach
<tr><td style="padding:10px 0;font-size:18px"><b>Total</b></td><td align="right" style="font-size:18px"><b>{{ $m($order->total_cents) }}</b></td></tr></table>
<p style="font-size:15px;line-height:1.5;margin:6px 0 0">{{ $order->is_scheduled ? 'Arriving' : 'Expected' }} {{ $order->window_start->format('l, F j, g:i a') }} to {{ $order->window_end->format('g:i a') }}<br>{{ $order->line1 }}{{ $order->unit ? ', unit '.$order->unit : '' }}, {{ $order->city }}</p>
<p style="font-size:15px;line-height:1.5">Delivery PIN: <b style="font-size:20px">{{ $order->delivery_pin }}</b>. Give it to the driver only when the box is in your hands.</p></td></tr>
@endif
<tr><td style="padding:18px 28px 28px;font-size:13px;color:#7A5236">Everything is made in one shared kitchen, so any cookie may contain traces of any allergen listed on our site.</td></tr>
</table></td></tr></table></body></html>
