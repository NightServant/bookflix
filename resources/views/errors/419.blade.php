@extends('errors::layout')

@section('title', __('Page expired'))
@section('code', '419')
@section('heading', __("This page has expired"))
@section('body', __('Your session timed out. Go back, refresh the page and try again.'))
