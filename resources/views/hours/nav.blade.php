<h1 class="text-2xl font-semibold">Hours</h1>
@if(session('status'))<p class="mt-3 text-sm text-emerald-400">{{ session('status') }}</p>@endif
@if($errors->any())
    <ul class="mt-3 text-sm text-red-400">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
@endif
