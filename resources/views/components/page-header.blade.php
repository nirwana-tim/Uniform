{{--
  Page Header Component
  Props:
    - $title: string — Page title (H1)
    - $subtitle: string (optional) — Short description
  Slots:
    - $actions (optional) — Button / action on the right
    - $breadcrumb (optional) — Override breadcrumb
--}}
@props(['title', 'subtitle' => null])

<div class="mb-6">
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div class="min-w-0">
            @isset($breadcrumb)
                <nav class="flex flex-wrap items-center gap-1.5 text-xs text-gray-400 mb-1">
                    {{ $breadcrumb }}
                </nav>
            @endisset

            <h1 class="text-2xl font-bold text-gray-800 leading-tight">{{ $title }}</h1>

            @if($subtitle)
                <p class="mt-1 text-sm text-gray-500">{{ $subtitle }}</p>
            @endif
        </div>

        @isset($actions)
            <div class="flex flex-wrap items-center gap-2 sm:flex-shrink-0 sm:mt-1">
                {{ $actions }}
            </div>
        @endisset
    </div>
</div>
