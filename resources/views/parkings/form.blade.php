@extends('layouts.app')

@section('title', $parking->exists ? 'Редактирование парковки' : 'Новая парковка')

@section('content')
    <form method="POST"
          action="{{ $parking->exists
              ? route('parkings.update', $parking)
              : route('parkings.store') }}"
          class="max-w-2xl space-y-5 rounded-xl border border-slate-200 bg-white p-6">
        @csrf

        @if ($parking->exists)
            @method('PUT')
        @endif

        @foreach (['name' => 'Название', 'address' => 'Адрес'] as $field => $label)
            <div>
                <label for="{{ $field }}" class="mb-2 block font-medium">
                    {{ $label }}
                </label>

                <input id="{{ $field }}"
                       name="{{ $field }}"
                       type="text"
                       value="{{ old($field, $parking->{$field}) }}"
                       maxlength="255"
                       required
                       class="w-full rounded-lg border border-slate-400 p-3 focus:outline-2 focus:outline-blue-600">

                @error($field)
                    <p role="alert" class="mt-1 text-sm text-red-700">
                        {{ $message }}
                    </p>
                @enderror
            </div>
        @endforeach

        <div>
            <label for="type" class="mb-2 block font-medium">Тип парковки</label>

            <select id="type"
                    name="type"
                    required
                    class="w-full rounded-lg border border-slate-400 p-3">
                @foreach ($types as $value => $label)
                    <option value="{{ $value }}"
                            @selected(old('type', $parking->type ?? 'outdoor') === $value)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>

            @error('type')
                <p role="alert" class="mt-1 text-sm text-red-700">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <div>
            <input type="hidden" name="is_active" value="0">

            <label class="flex min-h-11 cursor-pointer items-center gap-3">
                <input type="checkbox"
                       name="is_active"
                       value="1"
                       @checked(old('is_active', $parking->is_active))
                       class="size-5 accent-blue-600">
                Открыта для новых бронирований
            </label>

            @error('is_active')
                <p role="alert" class="mt-1 text-sm text-red-700">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <div class="flex flex-wrap gap-3">
            <button type="submit"
                    class="min-h-11 cursor-pointer rounded-lg bg-blue-600 px-5 text-white hover:bg-blue-700">
                Сохранить
            </button>

            <a href="{{ route('parkings.index') }}"
               wire:navigate
               class="inline-flex min-h-11 items-center rounded-lg px-4 hover:bg-slate-100">
                Отмена
            </a>
        </div>
    </form>
@endsection