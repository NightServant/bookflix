@props(['title', 'description', 'eyebrow' => null])

{{-- The head of every admin page: the page header with the page's buttons on the right. The sidebar is the way between pages; a page that sits
     under another (a record's edit page) gets its way up from the layout's breadcrumb trail (App\Admin\AdminTrail). --}}
<div>
    <x-page-header :eyebrow="$eyebrow" :title="$title" :description="$description">
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
    </x-page-header>
</div>
