# Creating Space Core

Site plugin for creatingspacetherapy.com (Cetaya Digital, client code CRE).

## Events from TheraSaaS

Events, workshops and groups are sold on TheraSaaS (booking, payment and HIPAA-compliant forms). The website only lists them.

1. **Events → Add from TheraSaaS**: paste the event link (`https://link.therasaas.com/events/event-details/<24-hex id>`).
2. The plugin reads the page and creates a **draft** event with the title, description, dates, location, price and cover image.
3. Add an **event type**, check the **excerpt** (card text) and publish.

### What syncs and what doesn't

| From TheraSaaS (overwritten on every sync) | Website only (never overwritten) |
|---|---|
| Title, description, start/end, timezone, location, host, cover image (featured image), lowest visible ticket price | Excerpt, event type, slug, price override, schedule note, SEOPress fields |

Sync runs daily (`cre_ts_sync` WP-cron) for every event that hasn't ended more than a day ago, and on **Refresh now** in the event's TheraSaaS box. When anything changes, WP Rocket's cache is cleared. A failed fetch keeps the last good data and shows the error in the list and the edit screen.

### Where the data comes from

- **The event page** is server-rendered Nuxt 3 (a white-labelled GoHighLevel events app). The full event record is in `<script id="__NUXT_DATA__">`, a [devalue](https://github.com/Rich-Harris/devalue)-encoded flat array; `data["event-social-meta-<id>"]` holds it. If that ever disappears, the plugin falls back to the Open Graph tags (title, summary, image) and flags the event "partial".
- **Prices** come from the public, unauthenticated endpoint `https://backend.leadconnectorhq.com/events-management/public/events/<id>/tickets` (the same call the TheraSaaS page makes). This is undocumented; if it fails, the price is left as is and the override field still works.

### On the front end

- Post type `cre_event`, archive `/events/`, singles `/events/<slug>/`. Taxonomy `event-type` (registered by ACF) is attached to it.
- Every front-end list of `cre_event` (including Breakdance Posts Loops) shows **upcoming events only, soonest first**. Ended events stay published; pass `'cre_include_past' => true` in query args to include them.
- **Breakdance dynamic data**, category "Creating Space events": `cre_event_date`, `cre_event_time`, `cre_event_location`, `cre_event_price`, `cre_event_organizer`, `cre_event_status`, `cre_event_booking_url` (URL type, for button links).
- **Breakdance element condition** "TheraSaaS event" is/is not Upcoming / Ended, for showing the booking button or an "ended" notice.
- **Shortcodes** (names kept from the old Events Calendar snippet): `[event_start_date]`, `[event_start_time]` (time range), `[event_end_time]`, `[event_venue]`, `[event_ticket_price]`, `[event_ticket_link]` (plain URL). Each takes `post="<id>"`.
- Dates and times are always shown in the event's own timezone (e.g. "Jan 5 – Feb 9, 2027", "1:00 – 1:45 PM CST"), whatever WordPress's timezone is.

### Filters

- `cre_ts_allowed_hosts` (array): hosts accepted for event links. Default `['link.therasaas.com']`.
- `cre_ts_tickets_endpoint` (string, id): the tickets URL.
- `cre_event_online_label` (string): "Online".

## Updates

The plugin updates itself from this repo's latest GitHub release. The site needs a fine-grained token (Contents: read-only on this repo) in `wp-config.php`:

```php
define( 'GITHUB_ACCESS_TOKEN', '…' );
```

**Release:** bump `Version:` and `CRE_CORE_VERSION` in `creatingspace-core.php`, add a CHANGELOG entry, run the tests, commit, then:

```sh
git tag vX.Y.Z && git push origin main --tags
gh release create vX.Y.Z --title "vX.Y.Z" --notes "…"
```

## Tests

No Composer needed:

```sh
php tests/run.php
```

The fixture `tests/fixtures/midday-reset.html` is the TheraSaaS page as fetched on 2026-12-17.
