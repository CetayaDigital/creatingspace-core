# Changelog

## 0.1.0 (2026-12-17)

- Events from TheraSaaS: post type `cre_event` (`/events/`), created from a TheraSaaS event link and kept in sync daily or on Refresh now.
- Reads the event from the page's Nuxt payload (Open Graph fallback) and the price from the public tickets endpoint.
- Cleaned description, sideloaded cover image, price override and schedule note.
- Front-end lists show upcoming events only, soonest first.
- Breakdance dynamic data fields, an "upcoming / ended" element condition, and the legacy `[event_*]` shortcodes.
- Updates from private GitHub releases.
