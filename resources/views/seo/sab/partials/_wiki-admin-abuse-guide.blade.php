@php
  $adminSchedule = is_array($adminAbuse ?? null) ? $adminAbuse : [];
  $adminEvent = is_array($adminSchedule['admin_abuse'] ?? null) ? $adminSchedule['admin_abuse'] : null;
  $tacoEvent = is_array($adminSchedule['taco_tuesday'] ?? null) ? $adminSchedule['taco_tuesday'] : null;
  $specialEvent = is_array($adminSchedule['special_window'] ?? null) ? $adminSchedule['special_window'] : null;
  $nextUpEvent = is_array($adminSchedule['next_up'] ?? null) ? $adminSchedule['next_up'] : null;
  $todayVerdict = (string) ($adminSchedule['today_verdict'] ?? 'not_confirmed');
  $timezoneRows = is_array($adminSchedule['timezone_rows'] ?? null) ? $adminSchedule['timezone_rows'] : [];
  $mechanics = array_values(array_filter((array) ($adminSchedule['mechanics'] ?? [])));
  $updatesData = is_array($adminAbuseUpdates ?? null) ? $adminAbuseUpdates : [];
  $updateEntries = is_array($updatesData['entries'] ?? null) ? $updatesData['entries'] : [];
  $updatesVerifiedAt = (string) ($updatesData['verified_at'] ?? '');
  $mechanicCopy = [
    'Luck multipliers' => 'Hosts can raise spawn luck for a short window. That can make rarer Brainrots and Lucky Blocks appear more often than a normal session. The exact multiplier is not stored here, so this page does not invent a number.',
    'Lucky Blocks' => 'Lucky Blocks are the most common stored Admin Abuse obtain path. Open a linked Lucky Block for its Exist Count and SAB Value instead of treating every block as a guaranteed drop.',
    'Limited machines or events' => 'Some windows open a limited machine or a short event that is not in the regular shop. A recent Taco Tuesday example is the Taco Merchant, which is a dated window, not a weekly promise.',
    'Rare Brainrot spawns' => 'Rare or limited Brainrots can appear during the window and then leave the spawn pool. Confirm the stored obtain method on the product page before treating a name as an Admin Abuse exclusive.',
  ];
  $scheduleCards = [
    'admin_abuse' => ['label' => 'Next Admin Abuse', 'empty' => 'Admin Abuse time is not confirmed.', 'event' => $adminEvent],
    'taco_tuesday' => ['label' => 'Next Taco Tuesday', 'empty' => 'Taco Tuesday time is not confirmed.', 'event' => $tacoEvent],
  ];
  if ($specialEvent !== null) {
    $scheduleCards['special_window'] = [
      'label' => (string) ($specialEvent['label'] ?? 'Special Window'),
      'empty' => 'No special window scheduled.',
      'event' => $specialEvent,
    ];
  }
  $formatSsrCountdown = static function (?array $evt): string {
    if (! is_array($evt)) {
      return 'Not confirmed';
    }
    if (! empty($evt['is_live'])) {
      $rem = (int) ($evt['seconds_remaining'] ?? 0);
      $m = (int) floor($rem / 60);
      $s = $rem % 60;

      return 'Live now · Ends in '.sprintf('%02dm %02ds', $m, $s);
    }
    $sec = max(0, (int) ($evt['seconds_until'] ?? 0));
    $d = (int) floor($sec / 86400);
    $sec %= 86400;
    $h = (int) floor($sec / 3600);
    $sec %= 3600;
    $m = (int) floor($sec / 60);
    $s = $sec % 60;

    return sprintf('%dd %02dh %02dm %02ds', $d, $h, $m, $s);
  };
  $windowTypeLabels = [
    'holiday_special' => 'Holiday / Special',
    'saturday' => 'Saturday Window',
    'taco_tuesday' => 'Taco Tuesday',
    'code_drop' => 'Code & Riddle Drop',
  ];
@endphp

<nav class="sab-wiki-jumpbar" aria-label="On this page">
  <a href="#admin-abuse-status">Live Timer</a>
  <a href="#early-bird-and-schedule-shifts">Early Bird &amp; Holidays</a>
  <a href="#window-update-log">Update &amp; Drop Log</a>
  <a href="#admin-abuse-timezones">Timezone Converter</a>
  <a href="#saturday-updates">Saturday Notes</a>
  <a href="#topic-list">Drop Supply</a>
  <a href="#faq">FAQ</a>
</nav>

<section class="sab-wiki-panel sab-wiki-schedule sab-admin-tracker" id="admin-abuse-status">
  <div class="sab-admin-eyebrow">
    <h2>Admin Abuse schedule</h2>
    @if(($adminSchedule['status'] ?? '') === 'live')
    <span class="sab-wiki-status sab-wiki-status-live"><span class="sab-live-dot" aria-hidden="true"></span>Live Now</span>
    @endif
  </div>

  @if($adminEvent || $tacoEvent || $specialEvent)
  <div class="sab-admin-verdict sab-admin-verdict-{{ $todayVerdict }}" id="admin-abuse-quick">
    <p>
      @if($todayVerdict === 'live' && $nextUpEvent)
        <strong class="sab-verdict-highlight is-live">Live now:</strong> {{ $nextUpEvent['label'] }} ({{ $nextUpEvent['full_dual_time'] ?? $nextUpEvent['eastern_time'] }})
      @elseif($todayVerdict === 'today' && $nextUpEvent)
        <strong class="sab-verdict-highlight is-today">Scheduled today:</strong> {{ $nextUpEvent['label'] }} · {{ $nextUpEvent['full_dual_time'] ?? $nextUpEvent['eastern_time'] }}
      @else
        <strong>No window today</strong>
        @if($nextUpEvent)
          · Next up: <strong>{{ $nextUpEvent['label'] }}</strong> on {{ $nextUpEvent['full_dual_time'] ?? $nextUpEvent['eastern_time'] }}
        @endif
      @endif
      <span class="sab-admin-verdict-local" data-admin-verdict-local @if($nextUpEvent) data-target="{{ $nextUpEvent['next_event_at'] }}" data-label="{{ $nextUpEvent['label'] }}" @endif></span>
    </p>
    <p class="sab-admin-quick-summary">
      <strong>Quick Answer:</strong> Admin Abuse is a developer-hosted server event in Steal a Brainrot, not an exploit.
      @if($adminEvent)
        Weekly Saturday update Admin Abuse runs at <strong>{{ $adminEvent['dual_clock'] ?? $adminEvent['eastern_time'] }}</strong>{{ !empty($adminEvent['utc_clock']) ? ' ('.$adminEvent['utc_clock'].', '.$adminEvent['duration_label'].')' : '' }}.
      @endif
      @if($tacoEvent)
        Taco Tuesday Admin Abuse runs on Tuesdays at <strong>{{ $tacoEvent['dual_clock'] ?? $tacoEvent['eastern_time'] }}</strong>{{ !empty($tacoEvent['utc_clock']) ? ' ('.$tacoEvent['utc_clock'].', '.$tacoEvent['duration_label'].')' : '' }}.
      @endif
      @if($adminEvent || $tacoEvent)
        Sammy also frequently hands out <strong>Early Bird</strong> rewards (commonly a Secret Lucky Block) to players in-game around <strong>1 hour before</strong> the main start ({{ $nextUpEvent['early_bird_dual_clock'] ?? ($adminEvent['early_bird_dual_clock'] ?? ($tacoEvent['early_bird_dual_clock'] ?? '30–60 min early')) }}).
      @endif
    </p>
  </div>
  @else
  <div class="sab-admin-verdict sab-admin-verdict-not_confirmed" id="admin-abuse-quick">
    <h2 class="sab-admin-verdict-title">Quick Answer</h2>
    <p>The next Admin Abuse and Taco Tuesday times are not confirmed. This page does not guess a date or countdown. Admin Abuse is still a developer-hosted window, not an exploit; join only when a stored time appears on the status card.</p>
  </div>
  @endif

  <div class="sab-wiki-schedule-grid{{ count($scheduleCards) === 3 ? ' is-three' : '' }}">
    @foreach($scheduleCards as $key => $card)
    @php
      $event = is_array($card['event'] ?? null) ? $card['event'] : null;
      $isNextUp = $event !== null && $nextUpEvent !== null && ($nextUpEvent['key'] ?? '') === ($event['key'] ?? '');
      $discordTag = $event ? '<t:'.$event['unix_ts'].':F> (<t:'.$event['unix_ts'].':R>)' : '';
    @endphp
    <article class="sab-wiki-schedule-card{{ $isNextUp ? ' is-next-up' : '' }}{{ !empty($event['is_live']) ? ' is-live' : '' }}" data-admin-event-card="{{ $key }}">
      <div class="sab-admin-card-top">
        <h3>{{ $card['label'] }}</h3>
        @if(!empty($event['is_live']))
          <span class="sab-admin-pill is-live">LIVE NOW</span>
        @elseif($isNextUp)
          <span class="sab-admin-pill is-next">NEXT UP</span>
        @endif
      </div>
      @if($event)
      <div
        class="sab-wiki-countdown sab-wiki-timer"
        data-admin-abuse-countdown
        data-target="{{ $event['next_event_at'] }}"
        @if(!empty($event['ends_at'])) data-end-target="{{ $event['ends_at'] }}" @endif
        @if(!empty($event['duration_max_minutes'])) data-duration-min="{{ $event['duration_max_minutes'] }}" @endif
        aria-live="off"
      >{{ $formatSsrCountdown($event) }}</div>
      <div class="sab-admin-progress" data-admin-progress hidden><span data-admin-progress-bar></span></div>
      <p class="sab-wiki-schedule-local">Your local time: <time data-admin-abuse-local datetime="{{ $event['next_event_at'] }}">{{ $event['full_dual_time'] ?? $event['eastern_time'] }}</time></p>
      <p class="sab-wiki-schedule-time"><time datetime="{{ $event['next_event_at'] }}">{{ $event['eastern_time'] }}</time>{{ !empty($event['pacific_clock']) ? ' · '.$event['pacific_clock'].' / '.$event['utc_clock'] : '' }} · {{ $event['recurrence_label'] }} ({{ $event['duration_label'] }})</p>
      <div class="sab-admin-card-foot">
        <button type="button" class="sab-admin-copy-btn" data-copy-discord="{{ $discordTag }}">Copy Discord Time</button>
        @if(!empty($event['note']))
        <span class="sab-wiki-card-meta">{{ $event['note'] }}</span>
        @endif
      </div>
      @else
      <p class="sab-wiki-schedule-time">{{ $card['empty'] }}</p>
      <p class="sab-wiki-card-meta">Not confirmed. No date or countdown is guessed.</p>
      @endif
    </article>
    @endforeach
  </div>
  <p class="sab-wiki-source-note">
    Source checked: {{ $adminSchedule['source_checked_label'] ?? 'Unknown' }} · <a href="{{ \App\Services\Seo\SabWikiAdminAbuseScheduleService::ADMIN_ABUSE_SOURCE }}" rel="nofollow noopener">Admin Abuse source</a> · <a href="{{ \App\Services\Seo\SabWikiAdminAbuseScheduleService::TACO_TUESDAY_SOURCE }}" rel="nofollow noopener">Taco Tuesday source</a>
  </p>
</section>

@include('seo.sab.partials._email-subscribe-card', [
  'subscribeSource' => '/wiki/admin-abuse',
  'subscribeTitle' => 'Get Admin Abuse & Early Bird Email Alerts',
  'subscribeLead' => 'Never miss a Saturday update, Taco Tuesday, or 60-minute Early Bird Secret Lucky Block drop. Free email alerts with 1-click unsubscribe.',
])

<section class="sab-wiki-panel" id="early-bird-and-schedule-shifts" aria-labelledby="early-bird-shifts-title">
  <h2 id="early-bird-shifts-title">Early Bird Drops, New Year's &amp; Holiday Schedule Shifts</h2>
  <p>Standard weekly times can expand with pre-event warm-up drops, major holiday rotations, or surprise mini-events. Unconfirmed dates are omitted from the countdown cards until verified.</p>
  <div class="sab-wiki-definition-grid">
    <div class="sab-wiki-definition">
      <strong>Early Bird drops (~1 hour early)</strong>
      @php
        $earlySlotParts = [];
        if (!empty($adminEvent['early_bird_dual_clock'])) {
          $earlySlotParts[] = $adminEvent['early_bird_dual_clock'].' on Saturdays';
        }
        if (!empty($tacoEvent['early_bird_dual_clock'])) {
          $earlySlotParts[] = $tacoEvent['early_bird_dual_clock'].' on Tuesdays';
        }
      @endphp
      <p>Hosts regularly drop an Early Bird reward (most commonly a Secret Lucky Block) to players already logged into a server around 30 to 60 minutes before the main window starts.{{ $earlySlotParts !== [] ? ' For the current stored slots, Early Bird check-in opens around '.implode(' and ', $earlySlotParts).'.' : '' }}</p>
    </div>
    <div class="sab-wiki-definition">
      <strong>New Year's (Update 81) &amp; holiday shifts</strong>
      <p>Holiday stretches and milestone patches can shift or add extra server-wide windows, such as December's <a href="{{ rtrim($urlPrefix ?? '', '/') }}/news/steal-a-brainrot-christmas-update-80-wish-token-krampus-merchant-candy-cane-shop-ice-fishing">Update 80 40x Luck Christmas rotations</a>, the upcoming Update 81 New Year's Saturday window, and occasional Friday or Sunday mini-events. Major roadmap teasers also air during live banners, including Sammy's <a href="{{ rtrim($urlPrefix ?? '', '/') }}/news/steal-a-brainrot-2-release-date-summer-2027-update-no-wipe">Summer 2027 Steal a Brainrot 2 big-update announcement</a>.</p>
    </div>
    <div class="sab-wiki-definition">
      <strong>Verify real scarcity after drops</strong>
      <p>Event hype often inflates short-term trade offers. Before trading a fresh drop, check its live <a href="{{ $existCountHref }}">SAB Exist Count</a> and <a href="{{ $valueListHref }}">SAB Values</a>, then test multi-item offers in the <a href="{{ $calculatorHref }}">SAB Calculator</a> to separate common Lucky Block supply from scarce stock-capped collectibles.</p>
    </div>
  </div>
</section>

@if($updateEntries !== [])
<section class="sab-wiki-panel" id="window-update-log" aria-labelledby="window-update-log-title">
  <div class="sab-wiki-schedule-head">
    <div>
      <h2 id="window-update-log-title">Recent Windows &amp; What Changed</h2>
      <p>Rolling log of verified drops, luck peaks, capped codes, and machine changes. Each chip pulls live Exist Count, Income, and Trade Value from this site's catalog.</p>
    </div>
    @if($updatesVerifiedAt !== '')
    <span class="sab-wiki-status">Verified {{ $updatesVerifiedAt }}</span>
    @endif
  </div>
  <div class="sab-admin-filter-row" role="group" aria-label="Filter window updates">
    <button type="button" class="sab-wiki-rarity is-active" data-update-filter="all">All ({{ count($updateEntries) }})</button>
    <button type="button" class="sab-wiki-rarity" data-update-filter="holiday_special">Holiday &amp; Special</button>
    <button type="button" class="sab-wiki-rarity" data-update-filter="saturday">Saturday Windows</button>
    <button type="button" class="sab-wiki-rarity" data-update-filter="taco_tuesday">Taco Tuesday</button>
    <button type="button" class="sab-wiki-rarity" data-update-filter="code_drop">Code &amp; Riddle Drops</button>
  </div>
  <div class="sab-admin-log-list" data-update-log-list>
    @foreach($updateEntries as $entry)
    @php
      $wType = (string) ($entry['window_type'] ?? 'saturday');
      $typeLabel = $windowTypeLabels[$wType] ?? 'Window Update';
      $highlights = is_array($entry['highlights'] ?? null) ? $entry['highlights'] : [];
      $codes = is_array($entry['codes_dropped'] ?? null) ? $entry['codes_dropped'] : [];
      $items = is_array($entry['featured_items'] ?? null) ? $entry['featured_items'] : [];
    @endphp
    <article class="sab-admin-log-card" data-window-type="{{ $wType }}">
      <div class="sab-admin-log-head">
        <div class="sab-admin-log-meta">
          <span class="sab-admin-log-date">{{ $entry['date_label'] ?? ($entry['date'] ?? '') }}</span>
          <span class="sab-admin-badge is-{{ $wType }}">{{ $entry['badge'] ?? $typeLabel }}</span>
          @if(!empty($entry['luck_multiplier']))
          <span class="sab-admin-luck">{{ $entry['luck_multiplier'] }}</span>
          @endif
        </div>
        @if(!empty($entry['news_href']))
        <a class="sab-wiki-details" href="{{ $entry['news_href'] }}">Full notes →</a>
        @endif
      </div>
      <h3>{{ $entry['title'] ?? '' }}</h3>
      @if(!empty($entry['summary']))
      <p class="sab-admin-log-summary">{{ $entry['summary'] }}</p>
      @endif
      @if($highlights !== [])
      <ul class="sab-admin-log-highlights">
        @foreach($highlights as $line)
        <li>{{ $line }}</li>
        @endforeach
      </ul>
      @endif
      @if($codes !== [])
      <div class="sab-admin-code-row">
        @foreach($codes as $c)
        <span class="sab-admin-code-chip"><code>{{ $c['code'] }}</code>@if(!empty($c['note'])) <span>{{ $c['note'] }}</span>@endif</span>
        @endforeach
      </div>
      @endif
      @if($items !== [])
      <div class="sab-admin-drop-grid">
        @foreach($items as $item)
        <a class="sab-admin-drop-chip" href="{{ $item['productUrl'] }}">
          @if(!empty($item['imageSrc']))
          <img src="{{ $item['imageSrc'] }}" alt="{{ $item['name'] }}" width="40" height="40" loading="lazy" decoding="async">
          @else
          <span class="sab-admin-drop-fallback" aria-hidden="true">{{ strtoupper(substr((string) $item['name'], 0, 2)) }}</span>
          @endif
          <span class="sab-admin-drop-copy">
            <strong>{{ $item['name'] }}</strong>
            <span>{{ $item['existCountLabel'] ?? '—' }} Exist · {{ $item['incomeLabel'] ?? '—' }} · {{ $item['tradeValueLabel'] ?? 'Pending' }}</span>
          </span>
        </a>
        @endforeach
      </div>
      @endif
    </article>
    @endforeach
  </div>
</section>
@endif

<section class="sab-wiki-panel" id="admin-abuse-timezones">
  <div class="sab-wiki-schedule-head">
    <div>
      <h2>Admin Abuse time by timezone</h2>
      <p>These rows convert the next stored Eastern Time occurrence. Daylight saving time is applied automatically. Your browser timezone is highlighted when available.</p>
    </div>
    @if($timezoneRows !== [])
    <label class="sab-admin-tz-picker">
      <span class="sr-only">Select timezone</span>
      <select class="sab-wiki-sort" data-admin-tz-select>
        <option value="auto">Auto (Browser Timezone)</option>
        @foreach($timezoneRows as $row)
        <option value="{{ $row['timezone'] }}">{{ $row['label'] }} ({{ $row['timezone'] }})</option>
        @endforeach
      </select>
    </label>
    @endif
  </div>
  @if($timezoneRows !== [])
  <div class="sab-wiki-table-wrap sab-wiki-timezone-wrap">
    <table class="sab-wiki-table sab-wiki-timezone-table">
      <thead>
        <tr>
          <th scope="col">Timezone</th>
          <th scope="col">Next Admin Abuse</th>
          <th scope="col">Next Taco Tuesday</th>
        </tr>
      </thead>
      <tbody data-admin-tz-tbody>
        @foreach($timezoneRows as $row)
        <tr data-timezone-row="{{ $row['id'] }}" data-iana-tz="{{ $row['timezone'] }}">
          <td data-label="Timezone"><strong>{{ $row['label'] }}</strong> <span class="sab-admin-tz-badge" data-tz-you hidden>Your Timezone</span></td>
          <td data-label="Next Admin Abuse">
            @if(!empty($row['admin_abuse']['label']))
            <time datetime="{{ $row['admin_abuse']['datetime'] }}">{{ $row['admin_abuse']['label'] }}</time>
            @else
            Not confirmed
            @endif
          </td>
          <td data-label="Next Taco Tuesday">
            @if(!empty($row['taco_tuesday']['label']))
            <time datetime="{{ $row['taco_tuesday']['datetime'] }}">{{ $row['taco_tuesday']['label'] }}</time>
            @else
            Not confirmed
            @endif
          </td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  <div class="sab-wiki-more-wrap sab-admin-tz-more-wrap">
    <button type="button" class="sab-wiki-more-btn" data-admin-tz-toggle hidden>Show all {{ count($timezoneRows) }} timezones</button>
  </div>
  @else
  <p class="sab-wiki-empty">No timezone conversion is shown until a stored Admin Abuse or Taco Tuesday time exists.</p>
  @endif
  <p class="sab-wiki-schedule-note">Community schedule references can be delayed, canceled, or moved. A failed refresh keeps the last successful record and shows its checked time.</p>
</section>

<section class="sab-wiki-panel" id="saturday-updates">
  <h2>Recent Saturday updates</h2>
  <p>These are published Saturday update notes on this site. They are dated logs, not a promise of the same drops every week.</p>
  @if(!empty($saturdayUpdateNews))
  <div class="sab-wiki-card-list">
    @foreach($saturdayUpdateNews as $article)
    <article class="sab-wiki-card">
      <div>
        <a href="{{ $article['href'] }}">{{ $article['title'] }}</a>
        @if(!empty($article['dateLabel']))
        <p class="sab-wiki-card-meta">{{ $article['dateLabel'] }}</p>
        @endif
      </div>
      <a class="sab-wiki-details" href="{{ $article['href'] }}">Read update →</a>
    </article>
    @endforeach
  </div>
  @endif
  <div class="sab-wiki-tools">
    <a class="sab-wiki-tool" href="{{ $newsIndexHref }}">Open News</a>
  </div>
</section>

<section class="sab-wiki-panel" id="saturday-vs-taco-tuesday">
  <h2>Saturday Admin Abuse vs Taco Tuesday</h2>
  <p>Keep the two windows separate. Saturday is usually tied to the weekly update. Tuesday is its own themed window. Duration uses the stored label on each card.</p>
  <div class="sab-wiki-definition-grid sab-wiki-admin-compare">
    <div class="sab-wiki-definition">
      <strong>Saturday Admin Abuse</strong>
      <p>{{ $adminEvent['recurrence_label'] ?? 'Not confirmed' }}@if($adminEvent) · {{ $adminEvent['duration_label'] }}@endif. New catalog names from that weekend belong on the <a href="{{ $newsIndexHref }}">News</a> log. Use the Saturday update notes above for dated patch summaries, not a promise of the same drops every week.</p>
    </div>
    <div class="sab-wiki-definition">
      <strong>Taco Tuesday</strong>
      <p>{{ $tacoEvent['recurrence_label'] ?? 'Not confirmed' }}@if($tacoEvent) · {{ $tacoEvent['duration_label'] }}@endif. A recent Tuesday window opened a Taco Merchant. That obtain method is Taco Merchant, not a weekly fixed drop. Read the <a href="{{ $tacoTuesdayNewsHref }}">August 18 Taco Tuesday note</a>.</p>
    </div>
  </div>
  @if(!empty($tacoMerchantItems))
  <p class="sab-wiki-admin-example">Dated Taco Merchant examples:
    @foreach($tacoMerchantItems as $index => $item)
    <a href="{{ $item['href'] }}">{{ $item['name'] }}</a>@if($index < count($tacoMerchantItems) - 1), @endif
    @endforeach
    . Check Exist Count and SAB Values on each product before treating the name as current supply.
  </p>
  @endif
</section>

<section class="sab-wiki-panel" id="what-is-admin-abuse">
  <h2>What is Admin Abuse in Steal a Brainrot?</h2>
  <p>Admin Abuse is a limited window where a host uses in-game admin tools to change what can spawn. It is not a shop listing and it is not a glitch. Joining the window is not a ban reason. The stored length sits on the status card; missing duration stays Not confirmed.</p>
  <p>The window applies to servers that are already open, including a private server. That is why some players open a private server: the same window still runs, with fewer steal contests. It is a community preference, not a requirement.</p>
  <p>Taco Tuesday is listed here because players search both names. It is a separate Tuesday window, not another name for Saturday Admin Abuse.</p>
</section>

<section class="sab-wiki-panel" id="what-happens-admin-abuse">
  <h2>What typically happens during Admin Abuse?</h2>
  @if($mechanics !== [])
  <div class="sab-wiki-rebirth-steps">
    @foreach($mechanics as $mechanic)
    <div>
      <strong>{{ $mechanic }}</strong>
      <span>{{ $mechanicCopy[$mechanic] ?? 'This mechanic is stored on the source record. Unconfirmed extras stay off this page.' }}</span>
    </div>
    @endforeach
  </div>
  @else
  <p>No Admin Abuse mechanic is confirmed in the stored source yet. This page does not turn community guesses into game facts.</p>
  @endif
  <p>Use the related list below for Brainrots and Lucky Blocks whose stored obtain method explicitly mentions Admin Abuse, an Admin Event, or Taco Tuesday.</p>
</section>

<section class="sab-wiki-panel" id="how-to-join-admin-abuse">
  <h2>How to join Admin Abuse</h2>
  <p>This is a preparation list, not an official rulebook. Times can slip, so stay with the status card.</p>
  <div class="sab-wiki-rebirth-steps">
    <div><strong>1. Read the status card.</strong><span>If the card says Not confirmed, do not invent a start time. Live Now, Today, or Upcoming is the stored state.</span></div>
    <div><strong>2. Convert the time.</strong><span>Use the timezone table or the local conversion on the card. Eastern Time is the source display.</span></div>
    <div><strong>3. Log in early and clear space.</strong><span>Join before the stored start so you are already in a server. Clear parked copies you do not need so new drops have room. This is community prep, not a required slot count.</span></div>
    <div><strong>4. Move with the spawns.</strong><span>Lucky Blocks and limited spawns do not stay in one corner. Stay mobile, then open <a href="{{ $existCountHref }}">SAB Exist Count</a>, <a href="{{ $valueListHref }}">SAB Values</a>, and the <a href="{{ $calculatorHref }}">SAB Calculator</a> after the window.</span></div>
  </div>
  <div class="sab-wiki-rebirth-note">
    <strong>Private servers still see the same window</strong>
    <p>Some players use a private server to reduce steal contests. The stored window still applies. It is a preference, not a requirement.</p>
  </div>
</section>

<section class="sab-wiki-panel" id="after-admin-abuse">
  <h2>After the window</h2>
  <p>Exist Count and SAB Values can move after a busy window. Open the product page for any new copy before you trade. Use the <a href="{{ $calculatorHref }}">SAB Calculator</a> if the offer is a limited drop.</p>
  <div class="sab-wiki-definition-grid">
    <div class="sab-wiki-definition">
      <strong>Late join</strong>
      <p>You can still join after the stored start. The window is only as long as the stored duration, so a late join leaves less time. Extra minutes are not invented here.</p>
    </div>
    <div class="sab-wiki-definition">
      <strong>Lag during the window</strong>
      <p>Busy servers can hitch. Lower graphics or switch devices if the session stutters. This page does not treat lag as proof that the event was canceled.</p>
    </div>
  </div>
</section>

<section class="sab-wiki-panel" id="admin-abuse-rewards">
  <h2>Rewards and limited drops</h2>
  <p>Rewards and limited drops are listed only when the database stores a confirmed Admin Abuse or Taco Tuesday obtain method. Each linked item keeps its own rarity, Exist Count, and SAB Values instead of copying an external table.</p>
  @if($wikiPageTotal > 0)
  <div class="sab-wiki-card-list">
    @foreach(collect($wikiRows)->filter(fn (array $row): bool => in_array('admin-abuse', $row['topicKeys'] ?? [], true))->take(8) as $row)
    <article class="sab-wiki-card">
      <a href="{{ $row['productUrl'] }}">{{ $row['name'] }}</a>
      <span class="sab-wiki-card-meta">{{ $row['rarityLabel'] }} · {{ $row['existCountLabel'] }} Exist Count</span>
    </article>
    @endforeach
  </div>
  @else
  <p class="sab-wiki-empty">No confirmed limited drops are stored for this page yet.</p>
  @endif
</section>

<section class="sab-wiki-panel" id="admin-abuse-tools">
  <h2>Related SAB tools</h2>
  <div class="sab-wiki-tools">
    <a class="sab-wiki-tool" href="{{ $valueListHref }}">SAB Values</a>
    <a class="sab-wiki-tool" href="{{ $calculatorHref }}">SAB Calculator</a>
    <a class="sab-wiki-tool" href="{{ $existCountHref }}">SAB Exist Count</a>
    <a class="sab-wiki-tool" href="{{ $newsIndexHref }}">News and update log</a>
    <a class="sab-wiki-tool" href="{{ $wikiHref }}">Wiki hub</a>
    <a class="sab-wiki-tool" href="{{ $allBrainrotsHref }}">All Brainrots</a>
    @foreach(($wikiTopicLinks ?? []) as $link)
    <a class="sab-wiki-tool" href="{{ $link['href'] }}">{{ $link['label'] }}</a>
    @endforeach
  </div>
</section>
