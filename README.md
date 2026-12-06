# Community Plus

Piwigo plugin (Piwigo 16+) that lets the members of a photo club or any other
community **manage their photos and albums right in the gallery**, without admin
rights. Who may do what is decided by **roles at albums**, which the owners of
an album give themselves.

Community Plus is an **independent plugin** that replaces the plugin
[Community](https://github.com/plegall/Piwigo-community). It is not made by the
authors of Community.

![Album page with the tools of Community Plus in the toolbar of the theme](docs/screenshots/album-toolbar.jpg)

## Why Community Plus?

In many galleries a few admins do all the work: they create albums, sort photos,
fix titles, move and delete, because members can upload at most. Community Plus
hands this work to the people it belongs to, safely:

- **Everything happens in the gallery.** Members never see the admin area. The
  tools sit in the toolbar of the theme, where people look at their photos.
- **Owners decide, not only admins.** Whoever creates an album owns it and
  gives others the right to contribute, edit or manage it. A jury, an
  exhibition team or a project group runs its album on its own.
- **Mistakes can be undone.** Actions offer "Undo", deleted photos go to a
  personal trash, and questions name the consequences before anything
  irreversible happens.
- **One photo, many albums.** A photo can be in an exhibition, a calendar and a
  competition at the same time, each album with its own title and description
  for it, without copies of the file.
- **Built for photographers.** Upload keeps the order of the files and reads
  the title set in Lightroom; photos are arranged by drag and drop; links to
  albums keep working after renaming and moving.

## What it does more than Community

| | Community | Community Plus |
| --- | --- | --- |
| Who gives upload rights | Admins, in the admin area | Owners of an album and admins, in the gallery |
| Rights | Upload, optionally create sub-albums | Four roles: contribute, edit, manage, owner; inherited by sub-albums |
| Upload | A form with a flat list of all allowed albums; title, author and description apply to all files of an upload | From the album itself, also by dropping files; metadata per file, including the Lightroom title; the same file is not uploaded twice |
| Change own photos | Tags; delete | Title, description, author, tags, per album caption; add, move, remove, hand over to another member |
| Delete | Immediately and for good | Into a personal trash, restore within a set number of days |
| Albums | User albums | Home albums, create sub-albums, edit, arrange photos, move, delete; empty albums stay visible |
| Sharing | – | "Share" copies a lasting link (permalink) |
| Undo | – | For add, move, remove, delete, hand over, arrange, move album |

Community Plus has no moderation queue and no quotas for photos or storage.
Members upload into albums where they may contribute; owners and managers can
remove photos again.

## Features

- **Roles at albums:** contribute, edit, manage, owner, each including the one
  before. Roles are given to members, groups or all members and apply to all
  sub-albums. There are no denials.
- **Rights dialog in the gallery:** owners of an album and admins add members
  and groups, change and remove roles; inherited roles are shown, with a
  warning for members who do not see the album. Everybody else can **view the
  rights** behind the same symbol and sees whom to ask.
- **Home albums:** every member gets an album of their own at the first page
  view and is its owner.
- **Upload into the album:** from the toolbar or by dropping files on the page,
  in the order of the file names, with metadata from the file and without
  uploading the same file twice.
- **Selection mode:** select photos by click, shift-click or dragging, then add
  them to an album, move them, remove them from the album, delete them or hand
  them over to another member, with an album picker and "Undo".
- **Photo page:** a side panel for title, description, author and tags; in an
  album a photo was added to, its own caption there, with the original next to
  it. Share, add, move, remove and delete in the toolbar of the photo.
- **Edit album:** title, description, album photo, order of the photos and
  permalink, saved by themselves. **Arrange** photos by drag and drop, also
  photos on other pages of the album. Owners **move** and **delete** albums,
  with a question that names what changes.
- **Share:** copies a link to the album or photo; creates a permalink from the
  album name when there is none.
- **My photos and trash:** the name menu leads to the home album, to "My photos"
  (own contributions, also those in no album), for admins to "All photos", and
  to "Deleted photos" with restore and delete for good.
- **Settings page:** home albums (location, for whom), days in the trash,
  whether members see who belongs to a group, and the **takeover from
  Community**: user albums become home albums, upload rights become the role
  "contribute", with a preview of what is taken over.
- Five languages: English, German, French, Spanish, Italian.

## Screenshots

### Selection mode with the album picker

![Selected photos and the album picker](docs/screenshots/selection.jpg)

### Side panel on the photo page

With the caption of this album and the original.

![Side panel on the photo page](docs/screenshots/photo-panel.jpg)

### Edit album

![Side panel "Edit album"](docs/screenshots/edit-album.jpg)

### Arrange

Drag photos to their place, move a selection to the beginning or the end.

![Arrange view with all photos of the album](docs/screenshots/arrange.jpg)

### Rights dialog of an owner

![Rights dialog with the list of members and groups](docs/screenshots/rights.jpg)

## Requirements

- Piwigo 16
- Tested with the themes Bootstrap Darkroom, Elegant and Modus.
- Optional: the plugin Like & Bravo (version with the events for Community
  Plus) takes photos in a trash and photos in no album into account.

## Installation

1. Back up the database and the gallery files.
2. Install and activate Community Plus.
3. Under Plugins › Community Plus, check the settings. If Community is
   installed, look at the preview of the takeover, then take it over.
4. Deactivate Community. It should not run next to Community Plus.

## Known limitations

- Photos from an iPhone or iPad have no author, and screenshots have no date
  either; the files contain none. Community Plus does not fill them in. Who
  contributed a photo is shown on the photo page anyway.

## License

Copyright (C) 2026 Tilmann Haeberle

This program is free software; you can redistribute it and/or modify it under the
terms of the GNU General Public License as published by the Free Software
Foundation; either version 2 of the License, or (at your option) any later
version. See [LICENSE](LICENSE).
