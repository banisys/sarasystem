@if ($session['tone'] === 'live')
    <span @class(['relative flex size-3 shrink-0', 'ms-1' => $spaced ?? false]) title="در حال برگزاری">
        <span class="absolute inline-flex size-full animate-ping rounded-full bg-primary-500 opacity-75 motion-reduce:animate-none"></span>
        <span class="relative inline-flex size-3 animate-pulse rounded-full bg-primary-600 shadow-[0_0_6px_2px] shadow-primary-500/70 motion-reduce:animate-none"></span>
    </span>
@endif
