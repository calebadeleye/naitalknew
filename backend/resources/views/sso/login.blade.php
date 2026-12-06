@extends('sso.layout')
@section('title', 'Sign in')
@section('content')
  <h1>Sign in</h1>
  <p>{{ isset($client) && $client ? 'to continue to '.$client->name : 'One sign-in for NAI TALK services.' }}</p>
  @if (session('status'))<div class="status">{{ session('status') }}</div>@endif
  @isset($error)<div class="error" role="alert">{{ $error }}</div>@endisset
  @if ($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif
  <form method="post" action="{{ route('sso.login') }}">
    @csrf
    <label for="email">Email</label>
    <input id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus>
    <label for="password">Password</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    <button type="submit">Continue</button>
  </form>
@endsection
