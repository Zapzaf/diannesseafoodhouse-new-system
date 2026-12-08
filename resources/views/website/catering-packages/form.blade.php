@extends('layouts.app')

@section('page_title', ($package->exists ? 'Edit' : 'New').' Catering Package - Dianne\'s Seafood House')

@section('content')
    <x-page-header :title="$package->exists ? 'Edit Catering Package' : 'New Catering Package'" :subtitle="$package->name" icon="package">
        <a class="btn btn-primary" href="{{ route('website.catering-packages.index') }}">
            <i class="me-1" data-lucide="arrow-left"></i> Back
        </a>
    </x-page-header>

    <div class="container-xl px-4">
        @include('layouts.alerts')
        @if ($categories->isEmpty())
            <div class="alert alert-warning">
                Create a <a href="{{ route('website.catering-categories.create') }}">catering category</a> (e.g. Food Trays) first.
            </div>
        @endif
        <div class="card mb-4">
            <div class="card-header"><i class="me-1" data-lucide="edit-3"></i> Package Details</div>
            <div class="card-body">
                <form action="{{ $package->exists ? route('website.catering-packages.update', $package) : route('website.catering-packages.store') }}" method="POST">
                    @csrf
                    @if ($package->exists) @method('PUT') @endif
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold" for="catering_category_id">Category <span class="text-danger">*</span></label>
                            <select id="catering_category_id" name="catering_category_id" class="form-select @error('catering_category_id') is-invalid @enderror" required>
                                <option value="">Select category...</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((int) old('catering_category_id', $package->catering_category_id) === $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                            @error('catering_category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold" for="name">Package Name <span class="text-danger">*</span></label>
                            <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror"
                                   value="{{ old('name', $package->name) }}" placeholder="e.g. Pancit Canton Tray" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label fw-bold" for="subtitle">Subtitle</label>
                            <input type="text" id="subtitle" name="subtitle" class="form-control @error('subtitle') is-invalid @enderror"
                                   value="{{ old('subtitle', $package->subtitle) }}" placeholder="e.g. Good for family gatherings">
                            @error('subtitle')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold" for="pax_min">Pax (min)</label>
                            <input type="number" id="pax_min" name="pax_min" min="1" class="form-control @error('pax_min') is-invalid @enderror"
                                   value="{{ old('pax_min', $package->pax_min) }}" placeholder="e.g. 10">
                            @error('pax_min')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold" for="pax_max">Pax (max)</label>
                            <input type="number" id="pax_max" name="pax_max" min="1" class="form-control @error('pax_max') is-invalid @enderror"
                                   value="{{ old('pax_max', $package->pax_max) }}" placeholder="e.g. 15">
                            @error('pax_max')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold" for="price">Price (₱)</label>
                            <input type="number" id="price" name="price" min="0" step="0.01" class="form-control @error('price') is-invalid @enderror"
                                   value="{{ old('price', $package->price) }}" placeholder="Blank = on request">
                            @error('price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold" for="price_unit">Price Unit <span class="text-danger">*</span></label>
                            <select id="price_unit" name="price_unit" class="form-select @error('price_unit') is-invalid @enderror" required>
                                @foreach (\App\Models\CateringPackage::PRICE_UNITS as $unit)
                                    <option value="{{ $unit }}" @selected(old('price_unit', $package->price_unit) === $unit)>{{ ucfirst($unit) }}</option>
                                @endforeach
                            </select>
                            @error('price_unit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label fw-bold" for="inclusions">Inclusions / Details</label>
                            <textarea id="inclusions" name="inclusions" rows="6" class="form-control @error('inclusions') is-invalid @enderror"
                                      placeholder="One item per line">{{ old('inclusions', $package->inclusions) }}</textarea>
                            <div class="form-text">Each line is shown as a bullet on the website.</div>
                            @error('inclusions')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label fw-bold" for="sort_order">Display Order</label>
                            <input type="number" id="sort_order" name="sort_order" min="0" class="form-control @error('sort_order') is-invalid @enderror"
                                   value="{{ old('sort_order', $package->sort_order ?? 0) }}">
                            @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-9 mb-3 d-flex align-items-end gap-4">
                            <div>
                                <input type="hidden" name="is_active" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $package->is_active))>
                                    <label class="form-check-label fw-bold" for="is_active">Show on website</label>
                                </div>
                            </div>
                            <div>
                                <input type="hidden" name="is_featured" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="is_featured" name="is_featured" value="1" @checked(old('is_featured', $package->is_featured))>
                                    <label class="form-check-label fw-bold" for="is_featured">Featured (highlighted)</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('website.catering-packages.index') }}" class="btn btn-secondary text-light">Cancel</a>
                        <button type="submit" class="btn btn-primary"><i data-lucide="save" class="me-1"></i> Save Package</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
