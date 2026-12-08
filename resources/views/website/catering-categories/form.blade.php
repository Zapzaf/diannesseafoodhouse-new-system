@extends('layouts.app')

@section('page_title', ($category->exists ? 'Edit' : 'New').' Catering Category - Dianne\'s Seafood House')

@section('content')
    <x-page-header :title="$category->exists ? 'Edit Catering Category' : 'New Catering Category'" :subtitle="$category->name" icon="layers">
        <a class="btn btn-primary" href="{{ route('website.catering-categories.index') }}">
            <i class="me-1" data-lucide="arrow-left"></i> Back
        </a>
    </x-page-header>

    <div class="container-xl px-4">
        @include('layouts.alerts')
        <div class="card mb-4">
            <div class="card-header"><i class="me-1" data-lucide="edit-3"></i> Category Details</div>
            <div class="card-body">
                <form action="{{ $category->exists ? route('website.catering-categories.update', $category) : route('website.catering-categories.store') }}" method="POST">
                    @csrf
                    @if ($category->exists) @method('PUT') @endif
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label class="form-label fw-bold" for="name">Category Name <span class="text-danger">*</span></label>
                            <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror"
                                   value="{{ old('name', $category->name) }}" placeholder="e.g. Food Trays, Buffet Packages" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold" for="sort_order">Display Order</label>
                            <input type="number" id="sort_order" name="sort_order" min="0" class="form-control @error('sort_order') is-invalid @enderror"
                                   value="{{ old('sort_order', $category->sort_order ?? 0) }}">
                            @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label fw-bold" for="description">Description</label>
                            <textarea id="description" name="description" rows="3" class="form-control @error('description') is-invalid @enderror"
                                      placeholder="Short line shown above this category on the website">{{ old('description', $category->description) }}</textarea>
                            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-12 mb-3">
                            <input type="hidden" name="is_active" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $category->is_active))>
                                <label class="form-check-label fw-bold" for="is_active">Show on website</label>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('website.catering-categories.index') }}" class="btn btn-secondary text-light">Cancel</a>
                        <button type="submit" class="btn btn-primary"><i data-lucide="save" class="me-1"></i> Save Category</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
