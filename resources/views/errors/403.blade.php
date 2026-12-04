@extends('errors::layout')

@section('title', __('Access denied'))
@section('code', '403')
@section('heading', __("You can't open this page"))
@section('body', __('Your account does not have access to this page. If you expected to, check you are signed in with the right account.'))
