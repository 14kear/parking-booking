@extends('layouts.app')
@section('title', $parking->name)
@section('content')
    <livewire:parking-map :parking="$parking" />
@endsection
