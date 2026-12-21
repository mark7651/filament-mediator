# 06: Rich-editor picture button

**What to build:** An editor presses the picture button in a rich editor, chooses a file from the library modal and it appears in the text. On save, every library file in that text is recorded as a place under the text's field name, so it counts as used and cannot be deleted. Based on proctor-api's rich-editor image plugin. Spec: `.scratch/spatie-v1/spec.md`.

**Blocked by:** 04

**Status:** ready-for-agent

- [ ] The plugin adds a toolbar button that inserts a library picture with its alt text
- [ ] Saving syncs the text's files as place rows; removing a picture from the text removes its row
- [ ] Rendered text points at the file's current URL after a replace
- [ ] Livewire tests of a fixture form with a rich editor
