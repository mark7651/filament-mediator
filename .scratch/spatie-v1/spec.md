---
title: Filament Mediator v1 on spatie/laravel-medialibrary
labels: [ready-for-agent]
---

## Problem Statement

Every new Laravel project with a Filament panel needs the same media library: a page of files, a field that picks a file for a record, a picture button in the rich editor, and a count of where each file is used. Two working versions exist today, one inside proctor-api and one inside airyads-laravel, both built on spatie/laravel-medialibrary, and both copied by hand. The published package `mark7651/filament-mediator` (v0.5.0) is the older design on its own tables and Glide, which neither project uses any more. A fix made in one project never reaches the other, and a new project starts by copying code again.

## Solution

Release `mark7651/filament-mediator` v1.0.0 on Packagist: a Filament 5 plugin with spatie/laravel-medialibrary underneath. A project installs it with `composer require mark7651/filament-mediator`, runs one install command, registers the plugin on a panel, and adds a trait to the models that hold files. Later fixes arrive through `composer update`. The code is extracted from proctor-api, with two ideas from airyads-laravel on top: prepared images on upload, and a places table that records every use of a file.

## User Stories

1. As a developer, I want to install the package with one `composer require`, so that a new project gets a media library in minutes.
2. As a developer, I want an install command that publishes the config and migrations and runs nothing destructive, so that I control when tables are created.
3. As a developer, I want to register the library on a panel with `MediatorPlugin::make()`, so that it appears in that panel's navigation.
4. As a developer, I want to set the navigation group, icon and sort on the plugin, so that the library fits the panel's menu.
5. As a developer, I want `composer update` to bring fixes without changes to my code within v1, so that every project stays current.
6. As a developer, I want the package to refuse to install on an unsupported stack, so that I never run it half-working.
7. As an editor, I want to see all files as a grid of thumbnails, so that I find a file by its look.
8. As an editor, I want to search files by name and alt text, so that I find a file in a large library.
9. As an editor, I want to filter by type (image, video, document), so that I see only what I need.
10. As an editor, I want an "unused" filter, so that I clean out files nothing points at.
11. As an editor, I want the grid to load more files as I scroll, so that a large library opens fast.
12. As an editor, I want to drop several files onto the page to upload them, so that adding files is quick.
13. As an editor, I want an upload over the size limit refused with a clear message, so that I know why it failed.
14. As an editor, I want a file type that is not allowed refused with a clear message, so that the library holds only allowed files.
15. As an editor, I want to open a file's details, so that I see its preview, name, size, sides, type, date and places of use.
16. As an editor, I want to change a file's name and alt text, so that the site reads well and is accessible.
17. As an editor, I want to replace a file with a new upload and keep every place it is used, so that I fix a picture without touching each record.
18. As an editor, I want to move to the next or previous file from the details, including with the keyboard, so that I review files one after another.
19. As an editor, I want to see in how many places a file is used, and open each record from the list, so that I know what a change will affect.
20. As an editor, I want deleting a used file to be refused with the list of places, so that no page loses a picture by accident.
21. As an editor, I want to select several files and delete them at once, with used files skipped and named, so that a clean-up is fast and safe.
22. As an editor, I want a picker field on a record form that opens the library in a modal, so that I choose an existing file instead of uploading a copy.
23. As an editor, I want a file I upload inside the picker to be chosen right away, so that I do not search for it afterwards.
24. As an editor, I want a picker that takes several files and keeps their order, so that I build a gallery.
25. As an editor, I want to remove a chosen file from a field, so that the record stops showing it.
26. As an editor, I want a field to accept only the kinds of file it is set to take, so that an image field never gets a PDF.
27. As an editor, I want a picture button in the rich editor that inserts a file from the library, so that text pictures come from the same library.
28. As an editor, I want a picture in a text to count as a use of that file, so that deleting it is refused like any other used file.
29. As an editor, I want phone photos turned the way they were shot and scaled to a sensible size, so that the site does not serve 12 MB sideways pictures.
30. As an editor, I want an image that is already small and upright stored as is, so that it is not re-encoded and loses no quality.
31. As an editor, I want an SVG with scripts cleaned on upload, so that the library cannot carry an attack.
32. As an editor, I want the interface in English or Ukrainian following the app locale, so that I work in my language.
33. As a developer, I want to read a record's files with `$post->file('cover')` and `$post->files('gallery')`, so that the front end gets them without joins I write myself.
34. As a developer, I want place rows written when a record saves through the field or the editor, so that I register nothing by hand.
35. As a developer, I want place rows removed when a record is deleted, so that a file stops counting a record that is gone.
36. As a developer, I want a soft-deleted record to keep its places until it is force-deleted, so that restoring it brings its files back.
37. As a developer, I want thumbnail and large URLs of a file, so that the API hands the front end ready links.
38. As a developer, I want to set the disk, directory, visibility, conversions, size limits, longest side and quality in a published config, so that each project tunes storage without forking.
39. As a developer, I want to replace the policy with my own, so that I decide who may view, upload, edit and delete.
40. As a developer, I want to scope which files a user sees and fill extra columns on new rows, so that a multi-tenant project fits.
41. As a developer, I want to publish and override the lang files and views, so that I add a language or adjust the look.
42. As a developer, I want a README covering install, panel, field, editor, trait, config, policy and update steps, so that the next project needs no other source.

## Implementation Decisions

- Package identity: `mark7651/filament-mediator`, same GitHub repo and Packagist entry. Work happens on the `v1` branch; it merges to `main` and is tagged `v1.0.0` only after approval. The v0.x tags stay as they are.
- Supported stack: PHP ^8.3, Laravel 13, Filament 5, Livewire 4, spatie/laravel-medialibrary 11. Nothing older.
- v0.x is not upgraded. Its own file table, the texts table, Glide thumbnails, the thumbnail controller and route, and the relink command are removed. The README says v0 to v1 has no upgrade path.
- Base code comes from proctor-api: the library Livewire component and its views and styles, the picker field, the rich-editor image plugin, the upload service and the media model accessors. Project-specific relations and names are removed on the way.
- Storage: every file is a spatie media row owned by one library owner model (one row, found or created on first use), in one collection. Conversions (thumbnail, large, webp) are spatie conversions defined from config. spatie's own `media` table and migration are used; the package adds only its own table.
- The package media model extends spatie's media model and is set as spatie's media model by the install instructions. Accessors give url, thumbnail url, large url, sides and a readable name.
- Places table (new, the only package-owned table): one row per use, with the file, the holding record (polymorphic), the field name, and the order. A file deleted at the database level never leaves orphan rows. It replaces proctor's config-driven scanning of columns and texts entirely; usage counts, the "unused" filter and delete refusal read only this table.
- `HasMediatorFiles` trait for host models: `file(field)` returns one media or null, `files(field)` returns an ordered collection, and the trait cleans up place rows on delete (and on force-delete for soft-deleting models). Host tables get no new columns.
- Picker field: chooses one or several files from the library modal, can be limited to kinds of file, keeps order for multiple, and on save syncs that record's place rows for its field name. It does not dehydrate into a column.
- Rich-editor plugin: a toolbar button that inserts a library picture into text. On save, the files found in the text sync as place rows under the field name of that text.
- Upload service: checks type and size limits from config, sanitises SVG, and prepares images the way airyads' PreparedImage does: turns by EXIF orientation, scales to the configured longest side, and hands the original back untouched when it is already upright, small enough and of the target type. Replace keeps the media id so every place stays valid.
- Access: the existing MediaPolicy shape (viewAny, view, create, update, delete, deleteAny) stays, and a project can swap it through config. The existing scope and filling hooks stay.
- Config keeps the current keys that still apply (types, step, ceilings, pictures, disk, directory, visibility, search) and drops the ones tied to Glide and the old tables.
- Translations: en and uk shipped, publishable. Views publishable.
- The existing GitHub Actions workflow is removed: tests run locally only.

## Testing Decisions

- A good test drives the package from the outside, the way a host project would, and checks what an editor or developer sees: rows, files on the fake disk, notifications, rendered output. It never asserts on private methods or internal structure.
- Three seams only:
  1. Livewire tests of the library page and of a fixture record form that uses the picker field and the rich-editor plugin.
  2. The `HasMediatorFiles` trait on a fixture model.
  3. The upload service given a real file (EXIF-rotated JPEG, oversized image, already-fine image, SVG with a script, file over the limit, disallowed type).
- Prior art: the repo's existing Testbench setup and fixtures (a panel provider, an Article model and form, policy fixtures) and its feature tests per area; proctor-api's media panel tests (media image, media uses) and airyads' site file and places tests show the behaviours worth porting.
- Tooling: Pest 5 on Orchestra Testbench 11, Pint and PHPStan. Run locally; no CI.

## Out of Scope

- Moving proctor-api or airyads-laravel onto the package (later sessions).
- Any upgrade path from v0.x.
- Several libraries or tabs on one page, per-owner filters, and the activity log (airyads ideas not taken).
- Support for Laravel 12, Filament 4 or older spatie versions.
- A headless core usable without Filament.
- An npm package: PHP code ships through Composer only.
- CI.

## Further Notes

- Packagist already watches the repo, so pushing the `v1.0.0` tag publishes it; confirm the GitHub hook on Packagist is active before tagging.
- Host install steps to document: require the package, publish spatie's migration if missing, run the install command, migrate, set the package media model in spatie's config, register the plugin, add the trait.
