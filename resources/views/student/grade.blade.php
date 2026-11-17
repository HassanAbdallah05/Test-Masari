@extends('layouts.auth')
@section('title', __('Grade level'))
@section('heading', __('Hi :name. Which grade are you in?', ['name' => $user->first_name ?: $user->name]))

@section('form')
{{-- The one thing asked after sign-up. Tapping a grade saves it and moves on. The buttons are never
     disabled: a disabled button's value is left out of the form, and the grade would not arrive. --}}
<form method="POST" action="{{ route('grade.store') }}" class="space-y-3" x-data="{ busy: false }" @submit="busy = true" :class="busy && 'pointer-events-none opacity-60'">
    @csrf
    @foreach (config('masari.stages') as $key => $label)
        <button name="stage" value="{{ $key }}" class="btn btn-white h-14 w-full justify-between px-5 text-base">
            {{ __($label) }}<x-icon name="arrow" :size="18" class="text-iris" />
        </button>
    @endforeach
    @error('stage')<p class="field-error">{{ $message }}</p>@enderror
</form>
@endsection
