# 05: Usage in the library

**What to build:** An editor sees in the library how many places use each file and opens each holding record from the details. The "unused" filter shows files nothing points at. Deleting a used file is refused with the list of places; a bulk delete removes the unused files and names the used ones it skipped. Everything reads only the places table. Spec: `.scratch/spatie-v1/spec.md`.

**Blocked by:** 04

**Status:** ready-for-agent

- [ ] Details list the places with a link to the record's edit page where the panel has one
- [ ] The "unused" filter
- [ ] Single delete of a used file is refused, naming the places
- [ ] Bulk delete skips used files and names them
- [ ] Livewire tests of the page with place rows created through the fixture form
