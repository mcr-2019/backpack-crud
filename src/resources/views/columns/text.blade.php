@php use Illuminate\Support\Str; @endphp
{{-- regular object attribute --}}
<td>{{ Str::limit(strip_tags($entry->{$column['name']}), 80, "[...]") }}</td>