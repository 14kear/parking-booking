@extends('layouts.app')
@section('title', $booking ? 'Изменить бронь' : 'Забронировать место')
@section('content')
    <livewire:booking-form :booking="$booking" />
@endsection
