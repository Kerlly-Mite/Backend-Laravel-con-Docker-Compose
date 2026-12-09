@if (session('ok'))
    <div class="flash ok" role="status">{{ session('ok') }}</div>
@endif
@if (session('error'))
    <div class="flash error" role="alert">{{ session('error') }}</div>
@endif
