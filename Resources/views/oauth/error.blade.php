@extends('layouts.app')

@section('title', __('Connect an app'))

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-6 col-md-offset-3">
            <div class="panel panel-default panel-shaded margin-top">
                <div class="panel-body">
                    <h3 class="margin-top-0">{{ __('This app cannot be connected') }}</h3>
                    <p>{{ $message }}</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
