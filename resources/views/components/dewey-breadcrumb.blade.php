@props(['deweyClass', 'leaf' => null])

@php
    // Explore, the class's ancestors and the class itself, as a trail (<x-breadcrumbs>). `leaf` (a story's title) ends the structured data only.
    $ancestors = app(\App\Classification\Dewey\DeweyHierarchy::class)->ancestors($deweyClass);
    $items = [
        [__('Explore the Library'), route('explore.index')],
        ...$ancestors->map(fn ($ancestor) => [$ancestor->code.' '.$ancestor->name, route('explore.show', $ancestor->code)])->all(),
        [$deweyClass->code.' '.$deweyClass->name, null],
    ];
@endphp

<x-breadcrumbs :items="$items" :leaf="$leaf" {{ $attributes }} />
