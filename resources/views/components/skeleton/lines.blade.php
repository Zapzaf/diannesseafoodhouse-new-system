@props(['lines' => 3])
{{-- Placeholder for a short list loaded by JavaScript (same markup as Skeleton.lines in skeleton.js). --}}
<div class="skeleton-lines" role="status">
    <span class="visually-hidden">Loading...</span>
    @for($line = 0; $line < $lines; $line++)
    <div class="skeleton skeleton-line"></div>
    @endfor
</div>
