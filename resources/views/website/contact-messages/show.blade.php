@extends('layouts.app')

@section('page_title', 'Message from '.$contactMessage->name.' - Dianne\'s Seafood House')

@section('content')
    <x-page-header title="Contact Message" :subtitle="$contactMessage->subject" icon="mail">
        <a class="btn btn-primary" href="{{ route('website.contact-messages.index') }}">
            <i class="me-1" data-lucide="arrow-left"></i> Back
        </a>
    </x-page-header>

    <div class="container-xl px-4">
        @include('layouts.alerts')
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="me-1" data-lucide="user"></i> {{ $contactMessage->name }}</span>
                <span class="text-muted small">{{ $contactMessage->created_at->format('M d, Y g:i A') }}</span>
            </div>
            <div class="card-body">
                <dl class="row">
                    <dt class="col-sm-2">Email</dt><dd class="col-sm-10"><a href="mailto:{{ $contactMessage->email }}?subject={{ rawurlencode('Re: '.$contactMessage->subject) }}">{{ $contactMessage->email }}</a></dd>
                    <dt class="col-sm-2">Phone</dt><dd class="col-sm-10">{{ $contactMessage->phone ?: '—' }}</dd>
                    <dt class="col-sm-2">Subject</dt><dd class="col-sm-10">{{ $contactMessage->subject }}</dd>
                </dl>
                <div class="border rounded p-3 bg-light" style="white-space: pre-line;">{{ $contactMessage->message }}</div>
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <form action="{{ route('website.contact-messages.unread', $contactMessage) }}" method="POST">
                    @csrf @method('PATCH')
                    <button type="submit" class="btn btn-outline-secondary"><i data-lucide="mail" class="me-1"></i> Mark unread</button>
                </form>
                <form action="{{ route('website.contact-messages.destroy', $contactMessage) }}" method="POST" onsubmit="return confirm('Delete this message?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger"><i data-lucide="trash-2" class="me-1"></i> Delete</button>
                </form>
            </div>
        </div>
    </div>
@endsection
