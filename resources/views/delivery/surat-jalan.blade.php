<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $do->sj_number }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/print.css') }}">
</head><body>
<div class="noprint"><button type="button" data-print>Print / Save as PDF</button></div>
@include('print.surat-jalan')
<script src="{{ asset('js/avos.js') }}"></script>
</body></html>
