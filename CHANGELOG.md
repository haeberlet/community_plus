# Changelog

## Unreleased

### Rights

- Roles at albums: contribute, edit, manage, owner; for members, groups or all
  members; inherited by all sub-albums.
- Rights dialog in the gallery for owners of an album and admins, with inherited
  roles, a warning for members who do not see the album, and protection of the
  last own owner entry.

### Albums

- Home albums: every member gets an album of their own at the first page view,
  at the location of the settings, and is its owner. A deleted home album comes
  back. While Community is still active, its user albums are taken over instead
  of creating a second album.
- "New sub-album" in the toolbar for everybody with at least "contribute": asks
  for the name and goes straight into the new album; its photos are sorted
  manually.
- Empty albums are shown to members with a role there, as a small list after the
  album tiles, and can be opened.

### Upload

- "Upload" in the toolbar for everybody with at least "contribute": opens the file
  selection at once; files can also be dropped on the album page. Files go up one
  after the other, sorted by name (2 before 10), in chunks of 4 MB, with
  placeholders and progress above the photos. The photos keep the order of the
  file names, e.g. of a numbered export from Lightroom.
- Title, description, author and date come from the file only; the XMP title of
  Lightroom is read as well.
- A file already in the gallery is not uploaded twice: an own photo, or one of
  others with "manage", is added to the album; otherwise it is skipped with a
  note. Works also after a conversion to WebP (own checksum of the original).
- A message at the end names uploaded, added and skipped files with the reason;
  new photos are briefly highlighted.

### Settings

- Settings page: home albums (location, for whom) and days in the trash.
- Takeover from Community with a preview: user albums become home albums,
  upload permissions become "contribute".
