# Changelog

## 0.1.2 (2026-12-17)

- Every sync fills an empty excerpt (the card subhead) and an empty SEOPress description from the TheraSaaS summary, whichever way the event was created. Text someone has written is never replaced.

## 0.1.1 (2026-12-17)

- Event type is chosen with radio buttons on the event screen (one type, existing types only, or None) instead of the free-text tag box. Quick Edit no longer shows the tag field.

## 0.1.0 (2026-12-17)

- Events from TheraSaaS: post type `cre_event` (`/events/`), created from a TheraSaaS event link and kept in sync daily or on Refresh now.
- Reads the event from the page's Nuxt payload (Open Graph fallback) and the price from the public tickets endpoint.
- Cleaned description, sideloaded cover image, price override and schedule note.
- Front-end lists show upcoming events only, soonest first.
- Breakdance dynamic data fields, an "upcoming / ended" element condition, and the legacy `[event_*]` shortcodes.
- Updates from private GitHub releases.
