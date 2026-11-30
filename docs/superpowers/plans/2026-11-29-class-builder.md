# Class Builder implementation plan

> Execute inline using Superpowers. Record verification in the delivery tracker.

**Goal** Give the registrar one term setup dialog for BSIT sections, optional headcounts, and reusable external subjects.

**Architecture** Keep definitions and term setup in the Explore page’s in-memory state. Pass the effective catalog to both builders. Use stable section and subject identities and retain the booking’s original time and card reference when setup changes.

**Scope** Build on the existing Vue and TypeScript preview. Preserve sample bookings and room-based routing. Use the archived BSIT transcription as a provisional curriculum and retain the fixture’s original codes and identities.

1. Add the term setup model, the provisional curriculum, and validation for section counts, headcounts, dependent records, codes, eligibility, and weekly time.
2. Add a two-panel Class Builder using the schedule dialog dimensions. Support staged section updates, optional headcounts, and creating, reusing, editing, and retiring external subject offerings.
3. Feed the effective data into Faculty Loading Cards, Assessment Card Builder, editor section navigation, external resource lookup, and schedule details. Keep placement validation and term locking in the page’s write handlers.
4. Test the term switch, removal protection, shared catalogs, external placement, headcount updates, and subject retirement. Check desktop and wide tablet layouts and keep phones viewing-only.
