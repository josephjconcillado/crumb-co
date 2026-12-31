{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach(['', 'shop', 'box', 'story'] as $p)<url><loc>{{ url($p) }}</loc></url>
@endforeach
@foreach($products as $p)<url><loc>{{ url('shop/'.$p->slug) }}</loc><lastmod>{{ $p->updated_at->toDateString() }}</lastmod></url>
@endforeach
</urlset>
