<x-sunrice-notifications::frame :brand="$brand" :locale="$locale" :preheader="$preheader">
    <h1 style="font-size:24px;line-height:1.3">{{ $heading }}</h1>
    {!! $safeBody !!}
</x-sunrice-notifications::frame>
