@extends('errors::layout')

@section('title', __('Briefly unavailable'))
@section('code', '503')
@section('heading', __("Bookflix is briefly unavailable"))
@section('body', __('We are doing maintenance. Try again in a few minutes.'))
