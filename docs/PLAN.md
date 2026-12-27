# Frambly — build plan

_On the web at frambly.app. A private site for an extended family and its
friends, about two things: **events** and **relationships**._

## Product

| Pillar | What it is |
|---|---|
| **Relationships** | Every person (with or without a login), their household, how they are related, and the **family tree**. Groups ("Ettinger cousins", "Lake friends") for people who are connected but not by blood. |
| **Events** | A shared calendar of family events. Each event has a host, a cover graphic, a guest list built from people, households and groups, household RSVPs, and (phase 3) an album that only its invitees can see. |

The two pillars feed each other: guest lists are built from relationships (a
household, a group, "everyone descended from Grandma"), and every event is a
moment in the family's story on a person's page.

Scale: a few hundred people, several dozen households, a few hosts to start.

## Decisions (from Chris, 2026-12)

- Fresh app on TrojanConnect's stack; **port pieces** from TrojanConnect (`~/Sites/alumni`), don't fork it.
- **RSVP:** one person answers for their whole household; each person is counted separately (yes / no / maybe per person).
- Guest lists differ per event; **everyone invited to an event can see its photos**.
- Admins start as a few hosts; extend later.
- Family **and** friends. Code lives in `christianmillet/millettinger`.
- The **family tree is core**, not an extra. The site is about **events and relationships**.
- It should feel like TrojanConnect's community **page for page**: a home page that is the experience (what's live, what's next, photos, people, connections), then drill-down pages: My page, tribe pages, the calendar, each event.
- **The event page is the hallmark**: the invitation before, the live place during (snapshots, clips, an embedded YouTube/Vimeo stream or a Zoom/FaceTime Join button), and the place to relive it after, even for people who missed it. Everything about an event in one place.
- **My page** is a person's filtered view: invitations waiting, what's new in their circles, birthdays.
- **Tribes** (Chris's word): the Millet tribe, the Ettinger tribe, and inside those Ettinger Illinois, Ettinger Florida, the Jeff Millet tribe; the Lopez tribe is *related* to the Millets without being inside them. Not strictly bloodlines, so friends belong too. Tribes nest, relate, have stewards, and each has a page. Inviting a tribe invites its sub-tribes too.
- **Prayer** stays (a big community thing in TrojanConnect).

## Stack

Laravel 13 · Inertia 2 · Vue 3 (plain JS, like TrojanConnect) · Tailwind 4
(the Laravel 13 skeleton's default; class names are the same as TrojanConnect's
Tailwind 3) · Pest · MySQL in production, SQLite in tests · database queue.

People are **members**: they come in once by an emailed link or invitation,
choose a password, and stay signed in. The emailed link stays as the way back
in for anyone who forgets it. Hosts invite people; there is no open registration.

Hosting: alongside TrojanConnect on the M4 server (Apache vhost + the same
`deploy.sh` pattern). Photos on private R2 storage, served through the app.

## Data model

- `people` — every person, login or not (kids, grandparents without email, the departed). Name, nickname, maiden name, birth/death dates, email, phone, `household_id`.
- `users` — an optional login on a person (`person_id`), with a `role`: `admin` · `host` · `member`.
- `households` — a family unit at one address; the RSVP unit.
- `relationships` — `(person_id, relative_id, relation)` written in both directions (ported from TrojanConnect's `Family::link`). Relations: spouse, parent, child, sibling, grandparent, grandchild, cousin, aunt_uncle, niece_nephew.
- `people.name_note` — a few words that tell apart relatives who share a name ("Jeff's son"). `Person::label()` adds it only while someone else goes by the same name; use it wherever a name is shown, and `displayName()` for logins and greetings.
- `dismissed_family_hints` — links `FamilyHints` suggested (a brother's father is probably yours) that someone said aren't right, so they aren't suggested again. Hints are offers; nothing is linked until a person accepts.
- `tribes` (`parent_id`, slug, cover) + `person_tribe` (`is_steward`) + `tribe_links` (related tribes, both directions).
- `photos` (photo or video, optional event, thumb) + `person_photo` tags · `comments` (on events and photos).
- `events` — title, description, start/end, all-day, location, cover image, RSVP deadline, status (draft/published/cancelled), host.
- `event_invitations` — the guest list as the host built it: rows naming a person, a household or a tribe.
- `rsvps` — the resolved guest list: one row per invited person, with status (pending/yes/no/maybe), who answered, and when. Re-synced when the guest list changes. **Visibility rule:** you can see an event (and later its album) if you have an `rsvps` row, or you host it, or you are an admin.

## What comes from TrojanConnect

| Piece | Status |
|---|---|
| Family links (`Family::link/unlink/inverse`) | **Ported** in phase 1 |
| Family tree chart (`Components/Tree`: model, layout, hover path + their tests) | **Ported** in phase 1; server side rewritten without the yearbook/inference parts |
| ICS calendar file | Phase 2 |
| Photo pipeline (private upload, variants job, per-viewer check, lightbox, mosaic) | Phase 3 |
| Comments, notifications (bell, push, digest) | Phase 4 |
| Role/ability pattern, "view as" impersonation | Phase 4 |
| Lineage story, relationship inference/suggestions | Later — needs real family data first |

## Phases

1. **Foundation (this PR).** Stack, email sign-in, people/households/relationships, family tree page, groups, events with guest lists, household RSVP, calendar list, seed data.
2. **Hosting tools.** Event create/edit UI with the guest-list picker, cover graphic upload, invitation email with .ics, reminders, RSVP deadline.
3. **Albums.** Per-event photo albums (TrojanConnect pipeline), visible to invitees.
4. **Community.** Comments on events/photos, notifications, person pages, "add a relative" from your own page, admin tools.
5. **Relationship-aware guest lists.** "Invite all of Grandma's descendants", birthdays and anniversaries on the calendar from the people data.

## Later: back into TrojanConnect

The events layer (guest lists, household RSVPs, albums) is kept self-contained so
it can be moved into TrojanConnect's community events, which today are public-only
with a simple "going" RSVP.
