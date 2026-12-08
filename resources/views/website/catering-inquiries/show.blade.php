@extends('layouts.app')

@section('page_title', 'Catering Inquiry '.$inquiry->reference_code.' - Dianne\'s Seafood House')

@section('content')
    <x-page-header title="Catering Inquiry" :subtitle="$inquiry->reference_code.' · '.$inquiry->client_name" icon="calendar-check">
        <a class="btn btn-primary" href="{{ route('website.catering-inquiries.index') }}">
            <i class="me-1" data-lucide="arrow-left"></i> Back
        </a>
    </x-page-header>

    <div class="container-xl px-4">
        @include('layouts.alerts')
        <div class="row">
            <div class="col-lg-6 mb-4">
                <div class="card h-100">
                    <div class="card-header"><i class="me-1" data-lucide="user"></i> Request</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4">Client</dt><dd class="col-sm-8">{{ $inquiry->client_name }}</dd>
                            <dt class="col-sm-4">Email</dt><dd class="col-sm-8"><a href="mailto:{{ $inquiry->email }}">{{ $inquiry->email }}</a></dd>
                            <dt class="col-sm-4">Phone</dt><dd class="col-sm-8"><a href="tel:{{ $inquiry->phone }}">{{ $inquiry->phone }}</a></dd>
                            <dt class="col-sm-4">Event type</dt><dd class="col-sm-8">{{ $inquiry->event_type }}</dd>
                            <dt class="col-sm-4">Venue</dt><dd class="col-sm-8">{{ $inquiry->venue_location }}</dd>
                            <dt class="col-sm-4">Package</dt>
                            <dd class="col-sm-8">
                                {{ $inquiry->preferred_package ?: '—' }}
                                @if ($inquiry->package?->category)
                                    <span class="text-muted small">({{ $inquiry->package->category->name }})</span>
                                @endif
                            </dd>
                            <dt class="col-sm-4">Received</dt><dd class="col-sm-8">{{ $inquiry->created_at->format('M d, Y g:i A') }}</dd>
                            <dt class="col-sm-4">Client notes</dt><dd class="col-sm-8" style="white-space: pre-line;">{{ $inquiry->notes ?: '—' }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 mb-4">
                <div class="card h-100">
                    <div class="card-header"><i class="me-1" data-lucide="edit-3"></i> Follow-up</div>
                    <div class="card-body">
                        <form action="{{ route('website.catering-inquiries.update', $inquiry) }}" method="POST">
                            @csrf @method('PUT')
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold" for="event_date">Event date</label>
                                    <input type="date" id="event_date" name="event_date" class="form-control @error('event_date') is-invalid @enderror"
                                           value="{{ old('event_date', $inquiry->event_date?->format('Y-m-d')) }}" required>
                                    @error('event_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold" for="estimated_guests">Pax</label>
                                    <input type="number" id="estimated_guests" name="estimated_guests" min="1" class="form-control @error('estimated_guests') is-invalid @enderror"
                                           value="{{ old('estimated_guests', $inquiry->estimated_guests) }}" required>
                                    @error('estimated_guests')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-12 mb-3">
                                    <label class="form-label fw-bold" for="status">Status</label>
                                    <select id="status" name="status" class="form-select @error('status') is-invalid @enderror">
                                        @foreach ($statuses as $status)
                                            <option value="{{ $status }}" @selected(old('status', $inquiry->status) === $status)>{{ ucfirst($status) }}</option>
                                        @endforeach
                                    </select>
                                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-12 mb-3">
                                    <label class="form-label fw-bold" for="admin_notes">Internal notes</label>
                                    <textarea id="admin_notes" name="admin_notes" rows="5" class="form-control @error('admin_notes') is-invalid @enderror"
                                              placeholder="Quotation, menu choices, follow-up calls...">{{ old('admin_notes', $inquiry->admin_notes) }}</textarea>
                                    @error('admin_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div class="d-flex justify-content-between gap-2">
                                <button type="submit" form="deleteInquiry" class="btn btn-outline-danger"><i data-lucide="trash-2" class="me-1"></i> Delete</button>
                                <button type="submit" class="btn btn-primary"><i data-lucide="save" class="me-1"></i> Save</button>
                            </div>
                        </form>
                        <form id="deleteInquiry" action="{{ route('website.catering-inquiries.destroy', $inquiry) }}" method="POST" onsubmit="return confirm('Delete this inquiry?')">
                            @csrf @method('DELETE')
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
