# Community Plus

Piwigo plugin (Piwigo 16+) that lets members manage photos and albums in the
gallery through **roles at albums**, without admin rights.

Community Plus is an **independent plugin** that replaces the plugin
[Community](https://github.com/plegall/Piwigo-community). It is not made by the
authors of Community.

Work in progress. The current state (milestones 1 to 3 and 4a) contains:

- **Roles at albums:** contribute, edit, manage, owner, each including the one
  before. Roles are given to members, groups or all members and apply to all
  sub-albums. There are no denials.
- **Rights dialog in the gallery:** owners of an album and admins open "Rights"
  in the toolbar of the album, add members and groups, change and remove roles.
  Inherited roles are shown, and a warning appears for members who do not see
  the album.
- **Home albums:** every member gets an album of their own at the first page
  view and is its owner. A deleted home album comes back.
- **New sub-album:** everybody with at least "contribute" creates sub-albums from
  the toolbar and becomes their owner.
- **Empty albums** are visible for members with a role there.
- **Upload into the album:** from the toolbar or by dropping files on the page,
  in the order of the file names, with metadata from the file (including the
  XMP title of Lightroom) and without uploading the same file twice.
- **Selection mode:** "Select" turns the header of the theme into the selection
  header. Click, shift-click or drag over photos, then add to an album, move,
  remove from the album, delete or hand over to another member, with an album
  picker, a question when only part of the selection is allowed, and "Undo".
- **Remove and delete:** "Remove from album" takes a photo out of one album.
  "Delete" takes an own photo out of all albums with a role and puts it into the
  trash of the person who deletes; copies in other albums stay.
- **My photos and trash:** the name menu leads to the home album, to "My photos"
  (own contributions, also those in no album), for admins to "All photos", and to
  "Deleted photos" with restore and delete for good. After a set number of days
  deleted photos are deleted for good.
- **Settings page:** home albums (location, for whom) and the number of days
  deleted photos stay in the trash.
- **Takeover from Community:** user albums become home albums, upload
  permissions become the role "contribute". A preview shows what is taken over,
  extended, simplified or left out. Community itself stays unchanged.

## Requirements

- Piwigo 16

## License

Copyright (C) 2026 Tilmann Haeberle

This program is free software; you can redistribute it and/or modify it under the
terms of the GNU General Public License as published by the Free Software
Foundation; either version 2 of the License, or (at your option) any later
version. See [LICENSE](LICENSE).
