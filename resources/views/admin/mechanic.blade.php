@extends('layouts.app')
@section('title', 'Edit '.$mechanic->name)

@section('content')
<div class="wrap page narrow">
    <h1>Edit {{ $mechanic->name }}</h1>
    <form method="POST" action="{{ url('/admin/mechanic/'.$mechanic->id) }}" enctype="multipart/form-data">
        @csrf @method('PUT')
        @include('admin.mechanic-fields')
        <button class="button">Save mechanic</button>
    </form>
</div>
@endsection
