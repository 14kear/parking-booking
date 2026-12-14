<svg viewBox="0 0 60 48" width="60" height="48" fill="none" stroke="currentColor" stroke-width="2.2"
    stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
    @if ($type === 'multilevel')
        <path d="M4 41h52M9 41V8h42v33M5 8h50M5 23h50M15 15h6m6 0h6m6 0h6" />
    @elseif ($type === 'underground')
        <path d="M4 17h52M10 17v24h40V17M10 6h16l9 7m-1-6 1 6-6 1" />
    @else
        <path d="M4 41h52M9 40V25M6 7h14v17H6zM11 20v-9h3a2.5 2.5 0 1 1 0 5h-3" />
        <circle cx="44" cy="12" r="5" stroke="#087e78" />
    @endif
    <path d="M20 38v-5l3-6h14l3 6v5H20zm0-5h20M23 39v2m14-2v2" fill="#dae7ff" />
</svg>
