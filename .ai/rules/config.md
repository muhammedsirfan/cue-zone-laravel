---
paths:
  - "resources/js/{config/nav.ts,lib/foundation-nav.ts,hooks/use-nav-items.ts}"
---

# Config

## Nav items must declare permission AND action

`useNavItems` fails CLOSED: an item with no `permission` is shown to nobody. Never rely on omitting it to make something public.

`action` defaults to `read`, which is wrong for entities that declare no read action. Check `FoundationEntity::actions()` before gating — Dashboard and Settings define only `access`, and gating them on the default silently hid them from every user because `read.dashboard` / `read.settings` are never seeded.

Nav gating is a visibility affordance only. The real control is the server-side gate on the route.
