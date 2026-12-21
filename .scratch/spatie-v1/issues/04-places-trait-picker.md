# 04: Places table, HasMediatorFiles and the picker field

**What to build:** A developer adds the HasMediatorFiles trait to a model and a picker field to its form. An editor opens the library in a modal from the field, chooses one or several files (or uploads one, which is chosen at once), reorders or removes them, and saves. The record's files are then readable with `file(field)` and `files(field)`, recorded as place rows, and cleaned up when the record goes. Spec: `.scratch/spatie-v1/spec.md`.

**Blocked by:** 03

**Status:** ready-for-agent

- [ ] Places table: file, holding record (polymorphic), field name, order; no orphan rows when a file is deleted at the database level
- [ ] Picker field for one or several files, limited to kinds of file, keeping order, with remove
- [ ] A file uploaded inside the picker is chosen at once
- [ ] Saving the form syncs the record's place rows for that field; nothing is written into a host column
- [ ] `file(field)` returns one file or null; `files(field)` returns an ordered collection
- [ ] Deleting a record removes its place rows; a soft-deleted record keeps them until force-delete
- [ ] Livewire tests of a fixture form and tests of the trait on a fixture model
