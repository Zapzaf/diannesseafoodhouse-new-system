@extends('layouts.app')

@section('page_title', 'Website Contact Details - Dianne\'s Seafood House')

@section('content')
    <x-page-header title="Website Contact Details" subtitle="Phone, emails, addresses and hours shown on the public website" icon="phone">
        <a class="btn btn-primary" href="{{ route('website.contact-messages.index') }}">
            <i class="me-1" data-lucide="mail"></i> Contact Messages
        </a>
    </x-page-header>

    <div class="container-xl px-4">
        @include('layouts.alerts')
        <div class="card mb-4">
            <div class="card-header"><i class="me-1" data-lucide="edit-3"></i> Contact Details</div>
            <div class="card-body">
                <form action="{{ route('website.contact-details.update') }}" method="POST">
                    @csrf @method('PUT')
                    <div class="row">
                        @foreach ($fields as $key => [$label])
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold" for="{{ $key }}">{{ $label }} <span class="text-danger">*</span></label>
                                <input type="{{ str_ends_with($key, 'email') ? 'email' : 'text' }}" id="{{ $key }}" name="{{ $key }}"
                                       class="form-control @error($key) is-invalid @enderror" value="{{ old($key, $values[$key]) }}" required>
                                @error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                    </div>
                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary"><i data-lucide="save" class="me-1"></i> Save Details</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
