@extends('sso.layout')
@section('title', 'Set up your authenticator')
@section('content')
  <h1>Set up your authenticator</h1>
  <p>NAI TALK sign-in always asks for a code from an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password, Authy…).</p>
  @isset($error)<div class="error" role="alert">{{ $error }}</div>@endisset
  @if ($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif
  <ol>
    <li>In the app, choose <strong>Add account → Enter a setup key</strong> and type this key (time-based):
      <div class="key mono">{{ $secret }}</div>
      <small>On this phone? <a href="{{ $uri }}">Open it in your authenticator app</a>.</small>
    </li>
    <li>We emailed a 6-digit set-up code to <strong>{{ $email }}</strong>.</li>
  </ol>
  <form method="post" action="{{ route('sso.enrol') }}">
    @csrf
    <label for="email_code">Code from the email</label>
    <input id="email_code" name="email_code" inputmode="numeric" autocomplete="off" maxlength="6" required>
    <label for="code">Code from the authenticator app</label>
    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
    <button type="submit">Turn on</button>
  </form>
@endsection
