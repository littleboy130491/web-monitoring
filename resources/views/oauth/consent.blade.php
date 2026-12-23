@extends('oauth.base')
@section('content')
<h1>Izinkan akses ke Web Monitor?</h1>
<p><strong>{{ $client->name }}</strong> meminta akses penuh sebagai {{ $user->email }}.</p>
<p>Aplikasi ini dapat membaca data monitoring, log dan potongan kode, menjalankan pemeriksaan dan analisis AI, serta menambah, mengubah, atau menghapus website dari daftar monitoring.</p>
<p>Nama aplikasi diberikan oleh pemohon. Pastikan Anda mengenali alamat tujuan ini:</p>
<code>{{ $request->query('redirect_uri') }}</code>
<footer>
@foreach(['Tolak','Izinkan akses'] as $i=>$label)
<form method="post" action="/oauth/authorize">@csrf
@if(!$i) @method('DELETE') @endif
<input type="hidden" name="auth_token" value="{{ $authToken }}">
<button class="{{ $i ? 'primary' : '' }}">{{ $label }}</button></form>
@endforeach
</footer>
@endsection