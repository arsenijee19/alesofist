<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach([route('home'),route('catalog'),route('service')] as $url)<url><loc>{{ $url }}</loc></url>@endforeach
@foreach($products as $product)<url><loc>{{ route('product',$product->slug) }}</loc></url>@endforeach
</urlset>
