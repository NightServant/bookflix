@extends('errors::layout')

@php
    // How long the throttle asked the client to wait, when the response says so; a minute otherwise.
    $retryAfter = isset($exception) && method_exists($exception, 'getHeaders') ? ($exception->getHeaders()['Retry-After'] ?? null) : null;
    $seconds = is_numeric($retryAfter) ? max(1, (int) $retryAfter) : 60;
@endphp

@section('title', __('Too many requests'))
@section('code', '429')
@section('heading', __('Too many requests'))
@section('body', trans_choice('Wait about :count second, then try again.|Wait about :count seconds, then try again.', $seconds))
