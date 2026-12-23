@extends('oauth.base')
@section('content')
<h1>Koneksi MCP</h1>
@forelse($clients as $client)
<article><strong>{{ $client->name }}</strong><code>{{ implode(', ', $client->redirect_uris) }}</code>
<form action="/oauth/connections/{{ $client->id }}" method="post">@csrf @method('DELETE')<button>Cabut akses</button></form></article>
@empty <p>Belum ada koneksi OAuth.</p> @endforelse
<a href="/admin">Kembali ke dashboard</a>
@endsection