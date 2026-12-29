@props(['columns', 'rows' => 8])
{{-- Placeholder rows for a table whose data is loaded by JavaScript (same markup as Skeleton.tableRows in skeleton.js). --}}
@for($row = 0; $row < $rows; $row++)
<tr class="skeleton-row" aria-hidden="true">@for($column = 0; $column < $columns; $column++)<td><div class="skeleton skeleton-line"></div></td>@endfor</tr>
@endfor
