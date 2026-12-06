@extends('sso.layout')
@section('title', 'Authenticator code')
@section('content')
  <h1>Enter your code</h1>
  <p>Open your authenticator app and type the 6-digit code for NAI TALK. Lost your phone? Use one of your recovery codes.</p>
  @isset($error)<div class="error" role="alert">{{ $error }}</div>@endisset
  @if ($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif
  <form method="post" action="{{ route('sso.code') }}">
    @csrf
    <label for="code">Code</label>
    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="11" required autofocus>
    <button type="submit">Sign in</button>
  </form>
@endsection
