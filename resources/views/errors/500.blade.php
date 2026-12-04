@extends('errors::layout')

@section('title', __('Something went wrong'))
@section('code', '500')
@section('heading', __("Something went wrong on our side"))
@section('body', __('It is not you. Try again in a moment.'))
