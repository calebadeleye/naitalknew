@extends('sso.layout')
@section('title', 'Signed in')
@section('content')
  <h1>You're signed in</h1>
  <p>as {{ $user->email }}</p>
  @if ($services->isNotEmpty())
    <p>Your services:</p>
    <ul>@foreach ($services as $service)<li>{{ $service->name }}</li>@endforeach</ul>
  @endif
  <form method="post" action="{{ route('sso.logout') }}">@csrf<button type="submit" class="secondary">Sign out</button></form>
  <form method="post" action="{{ route('sso.logout-everywhere') }}">@csrf<button type="submit" class="secondary">Sign out on every device and service</button></form>
  @if ($recent->isNotEmpty())
    <p style="margin-top:24px">Recent sign-in activity</p>
    <table>
      @foreach ($recent as $event)
        <tr><td>{{ $event->created_at?->format('j M H:i') }}</td><td>{{ str_replace('_', ' ', $event->event) }}{{ $event->client_id ? ' · '.$event->client_id : '' }}</td><td>{{ $event->ip }}</td></tr>
      @endforeach
    </table>
  @endif
@endsection
