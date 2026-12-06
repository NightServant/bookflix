{{--
    Free apps that open the files a reader keeps from Bookflix (Task 7.6, P7-R10): public, on the landing layout like /privacy and /terms. The list
    is config('bookflix.reading_apps'); each link goes only to the project's own site, in a new tab that is announced. Below `sm` each row stacks
    into a card (the ARIA roles keep it a table for screen readers once its display changes), so nothing scrolls sideways at 320 px.
--}}
@php($link = 'focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle')

<x-layouts::landing :title="__('Free reading apps')" :description="__('Free apps that open the books and comics you keep from Bookflix, each linked to its own site.')">
    <article class="px-gutter pt-28 pb-20 lg:pt-36 lg:pb-28">
        <div class="mx-auto max-w-[52rem]">
            <header>
                <h1 class="text-[clamp(2rem,4vw,3rem)] leading-[1.08] font-extrabold tracking-tight text-balance text-ink">{{ __('Free reading apps') }}</h1>
                <p class="mt-6 text-lead leading-snug text-ink text-pretty">{{ __('These free apps open the files Bookflix lets you download. Each link goes to the project\'s own site.') }}</p>
            </header>

            <table role="table" class="mt-12 w-full text-start text-body" data-help="reading-apps">
                <caption class="sr-only">{{ __('Free reading apps') }}</caption>
                <thead role="rowgroup" class="max-sm:sr-only">
                    <tr role="row" class="text-legal font-medium tracking-[0.18em] text-ink-subtle uppercase">
                        <th role="columnheader" scope="col" class="pe-6 pb-3 text-start font-medium">{{ __('App') }}</th>
                        <th role="columnheader" scope="col" class="pe-6 pb-3 text-start font-medium">{{ __('Works on') }}</th>
                        <th role="columnheader" scope="col" class="pe-6 pb-3 text-start font-medium">{{ __('Good for') }}</th>
                        <th role="columnheader" scope="col" class="pb-3 text-start font-medium">{{ __('Website') }}</th>
                    </tr>
                </thead>
                <tbody role="rowgroup" class="border-t border-hairline">
                    @foreach (config('bookflix.reading_apps') as $app)
                        <tr role="row" class="border-b border-hairline max-sm:grid max-sm:gap-1 max-sm:py-5" data-app="{{ $app['name'] }}">
                            <th role="rowheader" scope="row" class="py-4 pe-6 text-start align-top font-semibold text-ink max-sm:py-0 max-sm:text-lead">{{ $app['name'] }}</th>
                            <td role="cell" class="py-4 pe-6 align-top text-ink-subtle max-sm:py-0">
                                <span class="text-ink-muted sm:hidden">{{ __('Works on') }}:</span>
                                {{ __($app['platforms']) }}
                            </td>
                            <td role="cell" class="py-4 pe-6 align-top text-ink-subtle max-sm:py-0">
                                <span class="text-ink-muted sm:hidden">{{ __('Good for') }}:</span>
                                {{ __($app['good_for']) }}
                            </td>
                            <td role="cell" class="py-2 align-top max-sm:py-0">
                                <a href="{{ $app['url'] }}" target="_blank" rel="noopener noreferrer" class="{{ $link }} inline-flex min-h-11 items-center gap-1.5 max-sm:wrap-anywhere sm:whitespace-nowrap">
                                    <span>{{ parse_url($app['url'], PHP_URL_HOST) }}</span>
                                    <flux:icon name="arrow-top-right-on-square" variant="micro" class="shrink-0" />
                                    <span class="sr-only">{{ __('(opens in a new tab)') }}</span>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <p class="mt-10 text-body leading-relaxed text-ink-subtle text-pretty">
                {{ __('Bookflix is not affiliated with these projects. What you may upload and keep is in the') }}
                <a href="{{ route('legal.terms') }}" class="{{ $link }}">{{ __('Terms of Use') }}</a>{{ __(', and how Bookflix handles your data is in the') }}
                <a href="{{ route('legal.privacy') }}" class="{{ $link }}">{{ __('Privacy Policy') }}</a>.
            </p>
        </div>
    </article>
</x-layouts::landing>
