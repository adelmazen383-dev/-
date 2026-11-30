@props([
    'variant' => 'page', // 'page' | 'table' | 'cards' | 'stats'
    'rows' => 5,
])

@if($variant === 'stats')
    <div {{ $attributes->merge(['class' => 'grid grid-cols-2 lg:grid-cols-4 gap-3']) }}>
        @for($i = 0; $i < 4; $i++)
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-2.5">
                <div class="thiqa-skel h-3 w-24 rounded"></div>
                <div class="thiqa-skel h-7 w-28 rounded-md"></div>
                <div class="thiqa-skel h-2.5 w-20 rounded"></div>
            </div>
        @endfor
    </div>
@elseif($variant === 'table')
    <div {{ $attributes->merge(['class' => 'bg-white rounded-xl border border-slate-200 p-4 space-y-3']) }}>
        <div class="flex items-center justify-between gap-3 pb-2 border-b border-slate-100">
            <div class="thiqa-skel h-4 w-36 rounded"></div>
            <div class="thiqa-skel h-7 w-24 rounded-lg"></div>
        </div>
        @for($i = 0; $i < (int) $rows; $i++)
            <div class="flex items-center justify-between gap-3 py-2 border-b border-slate-50 last:border-0">
                <div class="space-y-1.5 flex-1">
                    <div class="thiqa-skel h-3.5 w-44 rounded"></div>
                    <div class="thiqa-skel h-2.5 w-28 rounded"></div>
                </div>
                <div class="thiqa-skel h-6 w-20 rounded-full shrink-0"></div>
            </div>
        @endfor
    </div>
@elseif($variant === 'cards')
    <div {{ $attributes->merge(['class' => 'grid grid-cols-1 sm:grid-cols-2 gap-3.5']) }}>
        @for($i = 0; $i < (int) $rows; $i++)
            <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-2.5">
                <div class="thiqa-skel h-4 w-40 rounded"></div>
                <div class="thiqa-skel h-3 w-full rounded"></div>
                <div class="thiqa-skel h-3 w-2/3 rounded"></div>
            </div>
        @endfor
    </div>
@else
    <div {{ $attributes->merge(['class' => 'space-y-4']) }}>
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex items-center justify-between gap-3">
            <div class="space-y-2 flex-1">
                <div class="thiqa-skel h-4 w-48 rounded"></div>
                <div class="thiqa-skel h-3 w-64 max-w-full rounded"></div>
            </div>
            <div class="thiqa-skel h-9 w-28 rounded-lg shrink-0"></div>
        </div>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @for($i = 0; $i < 4; $i++)
                <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-2">
                    <div class="thiqa-skel h-3 w-20 rounded"></div>
                    <div class="thiqa-skel h-6 w-24 rounded"></div>
                </div>
            @endfor
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
            @for($i = 0; $i < (int) $rows; $i++)
                <div class="flex items-center justify-between gap-3 py-1.5">
                    <div class="thiqa-skel h-3.5 w-1/2 rounded"></div>
                    <div class="thiqa-skel h-5 w-20 rounded-full"></div>
                </div>
            @endfor
        </div>
    </div>
@endif
