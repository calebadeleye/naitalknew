@extends('sso.layout')
@section('title', 'Sign-in problem')
@section('content')
  <h1>Something's not right</h1>
  <div class="error" role="alert">{{ $message }}</div>
@endsection
