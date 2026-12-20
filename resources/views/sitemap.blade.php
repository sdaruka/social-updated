{!! '<?xml version="1.0" encoding="UTF-8" ?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($urls as $uri => $data)
    <url>
        <loc>{{ url($uri) }}</loc>
        @if (!empty($data['lastmod']))
            <lastmod>{{ \Carbon\Carbon::parse($data['lastmod'])->tz('UTC')->toAtomString() }}</lastmod>
        @endif
        <changefreq>{{ $data['freq'] }}</changefreq>
        <priority>{{ $data['priority'] }}</priority>
    </url>
@endforeach
</urlset>

