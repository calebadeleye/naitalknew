@extends('sso.layout')
@section('title', 'Recovery codes')
@section('content')
  <h1>Save your recovery codes</h1>
  <p>Each code works once, in place of the authenticator code, if you lose your phone. Keep them in your password manager. They won't be shown again.</p>
  <div class="codes mono">
    @foreach ($codes as $code)<span>{{ $code }}</span>@endforeach
  </div>
  <a class="btn" href="{{ $continue }}">I've saved them, continue</a>
@endsection
