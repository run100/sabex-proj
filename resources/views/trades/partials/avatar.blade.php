@php
  $avatarUrl = trim((string) ($url ?? ''));
  $avatarSize = (int) ($size ?? 28);
  $avatarClass = 'trades-avatar'.($avatarSize >= 64 ? ' trades-avatar--lg' : '');
  $avatarLazy = ! empty($lazy) || (isset($cardIndex) && is_numeric($cardIndex) && (int) $cardIndex >= 4);
@endphp
@if($avatarUrl !== '')
  <img class="{{ $avatarClass }}" src="{{ $avatarUrl }}" alt="" width="{{ $avatarSize }}" height="{{ $avatarSize }}"@if($avatarLazy) loading="lazy"@endif decoding="async">
@else
  <img class="{{ $avatarClass }} trades-avatar--default" src="/static/img/trades-default-avatar.webp" alt="" width="{{ $avatarSize }}" height="{{ $avatarSize }}"@if($avatarLazy) loading="lazy"@endif decoding="async">
@endif
