<h1>{{ $header }}</h1>
<p>{{ $missing }}</p>
@foreach($items as $item)
<li>{{ $item }}</li>
@endforeach
<p>end</p>
