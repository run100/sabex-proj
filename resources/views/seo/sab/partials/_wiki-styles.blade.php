@once
@push('head')
<link rel="stylesheet" href="/static/css/sab-wiki.css?v={{ filemtime(public_path('static/css/sab-wiki.css')) }}" />
@endpush
@endonce
