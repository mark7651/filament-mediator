# 03: Library page on spatie

**What to build:** On a panel with the plugin registered, an editor opens the library page, sees the files as a grid of thumbnails, finds a file by search or type, loads more on scroll, drops several files to upload them, opens a file's details, renames it, sets its alt text, replaces it, steps to the next or previous file (also by keyboard), and deletes it. Based on proctor-api's library component, views and styles. Spec: `.scratch/spatie-v1/spec.md`.

**Blocked by:** 01

**Status:** ready-for-agent

- [ ] The plugin adds the page to navigation; group, icon and sort can be set on the plugin
- [ ] Grid, search by name and alt, type filter and load-more work against the spatie model
- [ ] Upload of several files, with refusals shown per file
- [ ] Details show preview, name, size, sides, type and date; name and alt save
- [ ] Replace keeps the id; next, previous and the keyboard walk the current result
- [ ] Single and bulk delete (usage protection comes in 05)
- [ ] Every action honours the policy
- [ ] Livewire tests of the page
