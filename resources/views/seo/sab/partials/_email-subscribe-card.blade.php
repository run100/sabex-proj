@php
  $subLocale = (string) ($locale ?? 'en');
  $subSource = (string) ($subscribeSource ?? request()->getPathInfo());
  $subTitle = (string) ($subscribeTitle ?? 'Get Free Steal a Brainrot Email Alerts');
  $subLead = (string) ($subscribeLead ?? 'Receive pre-event Admin Abuse reminders, verified code drops, and weekly SAB Values movers. Double opt-in, zero spam, 1-click unsubscribe.');
  $subDefaultTopics = is_array($subscribeDefaultTopics ?? null) && $subscribeDefaultTopics !== []
    ? $subscribeDefaultTopics
    : \App\Services\Seo\SabEmailSubscriptionStore::ALL_TOPICS;
  $subTopics = \App\Services\Seo\SabEmailSubscriptionStore::TOPIC_META;
@endphp

@once
@push('head')
<style>
  .sab-email-sub { margin:1.75rem 0; padding:1.25rem 1.35rem; border-radius:14px; border:1px solid rgba(34,211,238,0.28); background:linear-gradient(135deg, rgba(15,23,42,0.95) 0%, rgba(8,47,73,0.42) 100%); color:#e2e8f0; }
  .sab-email-sub__eyebrow { display:inline-block; font-size:0.7rem; font-weight:800; letter-spacing:0.08em; text-transform:uppercase; color:#67e8f9; margin-bottom:0.35rem; }
  .sab-email-sub__title { margin:0 0 0.35rem; font-size:1.125rem; font-weight:800; line-height:1.3; color:#f8fafc; }
  .sab-email-sub__lead { margin:0 0 0.9rem; font-size:0.86rem; line-height:1.55; color:#cbd5e1; max-width:46rem; }
  .sab-email-sub__topics { display:flex; flex-wrap:wrap; gap:0.55rem; margin-bottom:0.9rem; }
  .sab-email-sub__topic { display:inline-flex; align-items:center; gap:0.45rem; padding:0.4rem 0.7rem; border-radius:9px; border:1px solid rgba(148,163,184,0.24); background:rgba(2,6,23,0.62); font-size:0.8rem; font-weight:600; color:#e2e8f0; cursor:pointer; user-select:none; }
  .sab-email-sub__topic input { accent-color:#06b6d4; width:0.95rem; height:0.95rem; margin:0; cursor:pointer; }
  .sab-email-sub__row { display:flex; flex-wrap:wrap; gap:0.6rem; align-items:center; }
  .sab-email-sub__input { flex:1 1 240px; min-width:0; max-width:360px; padding:0.62rem 0.85rem; border-radius:10px; border:1px solid rgba(148,163,184,0.32); background:rgba(2,6,23,0.85); color:#f8fafc; font-size:0.9rem; outline:none; }
  .sab-email-sub__input:focus { border-color:#22d3ee; box-shadow:0 0 0 2px rgba(34,211,238,0.2); }
  .sab-email-sub__btn { padding:0.64rem 1.15rem; border-radius:10px; border:0; background:#0891b2; color:#ecfeff; font-size:0.875rem; font-weight:800; cursor:pointer; white-space:nowrap; transition:background 0.15s ease; }
  .sab-email-sub__btn:hover { background:#06b6d4; color:#042f2e; }
  .sab-email-sub__btn[disabled] { opacity:0.65; cursor:wait; }
  .sab-email-sub__hp { position:absolute; left:-9999px; width:1px; height:1px; opacity:0; pointer-events:none; }
  .sab-email-sub__msg { margin:0.65rem 0 0; font-size:0.82rem; line-height:1.45; min-height:1.2em; }
  .sab-email-sub__msg.is-ok { color:#6ee7b7; font-weight:600; }
  .sab-email-sub__msg.is-err { color:#fca5a5; font-weight:600; }
</style>
@endpush
@endonce

<section class="sab-email-sub" aria-label="Email alerts subscription" data-sab-subscribe-box>
  <span class="sab-email-sub__eyebrow">Free Email Alerts</span>
  <h2 class="sab-email-sub__title">{{ $subTitle }}</h2>
  <p class="sab-email-sub__lead">{{ $subLead }}</p>

  <form data-sab-subscribe-form novalidate>
    <input type="hidden" name="locale" value="{{ $subLocale }}">
    <input type="hidden" name="source_page" value="{{ $subSource }}">
    <div class="sab-email-sub__hp" aria-hidden="true">
      <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
    </div>

    <div class="sab-email-sub__topics" role="group" aria-label="Alert topics">
      @foreach($subTopics as $topicKey => $topicMeta)
      <label class="sab-email-sub__topic" title="{{ $topicMeta['desc'] }}">
        <input
          type="checkbox"
          name="topics[]"
          value="{{ $topicKey }}"
          @if(in_array($topicKey, $subDefaultTopics, true)) checked @endif
        >
        <span>{{ $topicMeta['label'] }}</span>
      </label>
      @endforeach
    </div>

    <div class="sab-email-sub__row">
      <label class="sr-only" for="sab-sub-email-{{ md5($subSource) }}">Email address</label>
      <input
        id="sab-sub-email-{{ md5($subSource) }}"
        class="sab-email-sub__input"
        type="email"
        name="email"
        required
        maxlength="254"
        autocomplete="email"
        placeholder="you@example.com"
      >
      <button type="submit" class="sab-email-sub__btn" data-sab-subscribe-btn>Subscribe Free</button>
    </div>

    <p class="sab-email-sub__msg" data-sab-subscribe-msg aria-live="polite"></p>
  </form>
</section>

@once
<script>
  (function () {
    document.querySelectorAll('[data-sab-subscribe-form]').forEach(function (form) {
      if (form.dataset.bound === '1') return;
      form.dataset.bound = '1';

      form.addEventListener('submit', function (event) {
        event.preventDefault();
        var msgEl = form.querySelector('[data-sab-subscribe-msg]');
        var btnEl = form.querySelector('[data-sab-subscribe-btn]');
        var emailInput = form.querySelector('input[name="email"]');
        var hpInput = form.querySelector('input[name="website"]');
        var localeInput = form.querySelector('input[name="locale"]');
        var sourceInput = form.querySelector('input[name="source_page"]');
        var topics = [];

        form.querySelectorAll('input[name="topics[]"]:checked').forEach(function (cb) {
          topics.push(cb.value);
        });

        var email = emailInput ? emailInput.value.trim() : '';
        if (!email || email.indexOf('@') === -1) {
          if (msgEl) {
            msgEl.className = 'sab-email-sub__msg is-err';
            msgEl.textContent = 'Please enter a valid email address.';
          }
          return;
        }
        if (topics.length === 0) {
          if (msgEl) {
            msgEl.className = 'sab-email-sub__msg is-err';
            msgEl.textContent = 'Select at least one alert topic above.';
          }
          return;
        }

        if (btnEl) btnEl.disabled = true;
        if (msgEl) {
          msgEl.className = 'sab-email-sub__msg';
          msgEl.textContent = 'Sending confirmation link...';
        }

        fetch('/api/v1/email-subscriptions', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
          },
          body: JSON.stringify({
            email: email,
            topics: topics,
            locale: localeInput ? localeInput.value : 'en',
            source_page: sourceInput ? sourceInput.value : window.location.pathname,
            website: hpInput ? hpInput.value : ''
          })
        })
          .then(function (resp) {
            return resp.json().catch(function () { return {}; }).then(function (data) {
              return { ok: resp.ok && data.ok !== false, data: data };
            });
          })
          .then(function (res) {
            if (!msgEl) return;
            if (res.ok) {
              msgEl.className = 'sab-email-sub__msg is-ok';
              msgEl.textContent = res.data.message || 'Check your inbox to confirm your alerts.';
              if (emailInput) emailInput.value = '';
            } else {
              msgEl.className = 'sab-email-sub__msg is-err';
              msgEl.textContent = res.data.message || 'Unable to subscribe right now. Please try again.';
            }
          })
          .catch(function () {
            if (msgEl) {
              msgEl.className = 'sab-email-sub__msg is-err';
              msgEl.textContent = 'Network error. Please try again in a moment.';
            }
          })
          .finally(function () {
            if (btnEl) btnEl.disabled = false;
          });
      });
    });
  })();
</script>
@endonce
