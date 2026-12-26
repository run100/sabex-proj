@php
  $needsWikiScript = ((int) ($wikiPageTotal ?? 0)) > 0
    || !empty($adminAbuseGuide)
    || !empty($adminAbuse)
    || (($wikiPageSlug ?? '') === \App\Services\Seo\SabWikiPageDefinitions::PAGE_WIKI_ADMIN_ABUSE);
@endphp
@if($needsWikiScript)
<script src="/static/js/sab-wiki.js?v={{ filemtime(public_path('static/js/sab-wiki.js')) }}" defer></script>
@endif
