# Changelog

## Unreleased

### Rights

- Roles at albums: contribute, edit, manage, owner; for members, groups or all
  members; inherited by all sub-albums.
- Rights dialog in the gallery for owners of an album and admins, with inherited
  roles, a warning for members who do not see the album, and protection of the
  last own owner entry. A click into the field opens the whole list ("All
  members", groups, members) without typing; typing filters it.

### Albums

- Home albums: every member gets an album of their own at the first page view,
  at the location of the settings, and is its owner. A deleted home album comes
  back. While Community is still active, its user albums are taken over instead
  of creating a second album.
- "New sub-album" in the toolbar for everybody with at least "contribute": asks
  for the name and goes straight into the new album; its photos are sorted
  manually. On the home page, admins get "New album" for an album at the top
  level.
- Empty albums are shown to members with a role there, as a small list after the
  album tiles, and can be opened.
- "Share" on the album page and the photo page copies the link to the album or to
  the photo in the album. Without a permalink, only members who may edit the
  album see it: a small window suggests a permalink from the album name
  (converted while typing, a leading year moves to the end, a taken name gets the
  parent album appended), creates it and copies the link. Old addresses keep
  working. Without HTTPS the window shows the link to copy by hand.
- "Edit album" (pencil in the toolbar, from "manage"): side panel with title,
  description, album photo (chosen from the photos of the album and its
  sub-albums), order of the photos (manual, date of capture, title, added to
  the gallery) and permalink; saved by itself, old links keep working. Saving
  an order also drops a sort chosen in the toolbar of the theme, so that the
  new order shows.
- "Arrange": a view with all photos of the album, also those on other pages of
  the theme; drag photos with the mouse, select several with click and
  shift-click, "To the beginning" and "To the end" (also on phones). Every
  change is saved, with "Undo"; the order becomes manual.
- "Move …" for owners: the album picker offers albums where one may create
  sub-albums, not the album itself or below it; the top level for admins.
  When inherited rights change or the album becomes private or locked, a
  question names it first. The album comes last at its new place; "Undo"
  restores place, order, visibility and access.
- "Delete album …" for owners: a question names the sub-albums and how many
  photos stay in other albums or will then lie only in "My photos" of their
  contributors; no trash, no undo. Then the page goes to the parent album.
- "View rights" for members without the symbol "Rights", with the same symbol:
  a small window lists the own rights, then owners ("gives the rights"),
  manage, edit and contribute, with the album an entry comes from; "Rights are
  given here by an admin" when the album has no owner.
- Groups show "you belong to it" in "Rights" and "View rights". With the new
  setting "Members see who belongs to a group" (off by default; admins always
  see them) groups can be opened to show their members, the own name first,
  also in the list for adding.
- The name of a home album is locked in the side panel; only admins change it.
- Home albums and albums from directories on the server cannot be moved or
  deleted from the gallery; albums that contain home albums cannot be deleted.

### Upload

- "Upload" in the toolbar for everybody with at least "contribute": opens the file
  selection at once; files can also be dropped on the album page. Files go up one
  after the other, sorted by name (2 before 10), in chunks of 4 MB, with
  placeholders and progress above the photos; while these are scrolled out of
  view, a small bar at the bottom of the screen shows the progress with
  "Cancel". The photos keep the order of the file names, e.g. of a numbered
  export from Lightroom.
- Title, description, author and date come from the file only; the XMP title of
  Lightroom is read as well.
- A file already in the gallery is not uploaded twice: an own photo, or one of
  others with "manage", is added to the album; otherwise it is skipped with a
  note. Works also after a conversion to WebP (own checksum of the original).
- A picture whose content does not match the extension of its name (e.g. a PNG
  or WebP named ".jpg") is skipped with the reason "file name extension does not
  match the content", the same check as in Piwigo 17; Piwigo 17 itself would end
  the upload with an error.
- A message at the end names uploaded, added and skipped files with the reason;
  the page stays where it was, and new photos in view are briefly highlighted.

### Selection mode

- "Select" comes first among the buttons of Community Plus, after a line that
  separates them from the buttons of the theme.
- "Select" turns the header of the theme into the selection header (Bootstrap
  Darkroom and Modus): the title stays, the count becomes "12 of 312 selected ·
  Select all · Clear selection", the buttons become the actions, then a line
  and "Done" (✕) at the far right. The header stays at the top while scrolling.
- A circle on every thumbnail; click, shift-click for a range, dragging with the
  mouse paints (with scrolling at the edges). "Select all" takes all photos of
  the album or list, also those not loaded yet (RV Thumb Scroller). Esc ends it.
- Actions in an album: add to album, move to album, remove from album (dashed
  circle with a minus), delete, hand over to a member. In "My photos", search
  results and other lists: add, delete, hand over.
- Album picker below the icon: search by album name, the last five targets and
  the own album, the tree of all albums that are a target for at least one
  selected photo, with album pictures.
- If an action is allowed only for part of the selection, it asks first.
- Every action that was carried out ends the selection mode; cancelling keeps
  the selection. "Undo" brings the photos back, not the selection mode.
- Messages stay until the next action, until the page is left or until they
  are closed; the same for the message after uploading.
- Messages with "Undo" (and "Open" for the target album). Adding copies the
  caption; moving takes it along; undoing puts the photos back at their place.
- Hand over: list of members; asks if the member cannot see some photos.

### Remove and delete

- "Remove from album" takes photos out of this album only, without the trash. If
  a photo then lies in no album, the message says so: it stays in "My photos" of
  its contributor.
- "Delete" is for own contributions (admins: any photo): the photo leaves all
  albums the user sees and has a role in (admins: all albums) and goes into his
  trash. Copies in other albums stay; the message counts them ("2 copies stay in
  albums you may not delete photos from.").
- An own photo that lies only in albums where the user may not contribute
  cannot be deleted: "Delete" is grey for it, and with other photos the
  question names it ("1 photo lies only in albums you may not delete photos
  from."). If nothing could be deleted after all, the message says so instead
  of "0 photos deleted".
- Photos in no album and deleted photos hang at a hidden album "Community Plus:
  photos without album" (private, granted to nobody), so they show up nowhere in
  the gallery and are not offered as orphans in the administration.

### My photos, trash, name menu

- Name menu (next to "Logout" and "Profile"): "My home album", "My photos",
  for admins "All photos", and "Deleted photos" with the number of photos in the
  trash.
- "My photos": own contributions in albums with a role, and own photos in no
  album ("without album" on the thumbnail), the most recently added first. "All
  photos" for admins: every photo of the gallery, also without album. Both are
  pages of the theme, with the photo page and paging through the list.
- "Deleted photos": a page of its own, the most recently deleted first, with
  "from "A" and "B" · 27 days left" on each thumbnail, in the trash of an admin
  with the contributor. "Restore" and "Delete for good" on the thumbnail (with
  the mouse when pointing at it), in the selection mode and in a large view of
  its own. Restore puts a photo back into every remembered album that still
  exists and in which the user still has a role, at its place, with its caption;
  the message names skipped albums. Delete for good always asks and deletes
  photos that lie in no album and in no other trash from the gallery.
- After the days of the settings, photos are deleted for good, checked at most
  once a day at a page view.
- Batch manager: prefilter "Photos of deleted users".
- With Like & Bravo: a photo in the own trash has no feedback in the bell; it
  comes back with the photo. An own photo in no album opens from the bell in
  "My photos". Names in the bell lead to the home album of the member. A photo
  in no album or only in a trash has no rating (no stars, no buttons).

### Photo page and captions

- In an album a photo was added to, the gallery shows its own title and
  description there: thumbnails, photo page, title of the browser tab, and in
  Bootstrap Darkroom the slideshow and the filmstrip. Elsewhere, e.g. in the
  search, the photo keeps its own title.
- Pencil, "Remove from album" and "Delete" in the toolbar of the photo page for
  everybody with at least "contribute" in the album; what one may not do with
  this photo is locked, with the reason as tooltip. The edit pencil of the core
  gives way to it in albums; admins open the admin area from the side panel.
- Side panel on the right (a sheet at the bottom on phones): title and
  description in this album, author, date of capture (locked) and tags; only
  existing tags, the field is missing when the gallery has none. Saved by
  itself while typing, when leaving a field and when paging; stays open while
  paging; Esc leaves the field, then the panel. "Contribution by" with "Hand
  over to member".
- Author and tags can be changed by whoever may edit the photo in an album it
  was uploaded or moved to, and by the contributor when it lies only in albums
  it was added to.
- "Remove from album" and "Delete" show the next photo, with "Undo".
- "Add to album" on every photo page a member sees, "Move to album" in an album
  with at least "contribute", with the album picker of the selection mode;
  moving shows the next photo. Both with "Open" and "Undo".
- In an album a photo was added to, the side panel also shows title and
  description of the original, with the album it lies in, when they differ;
  "Use the original" takes them over for this album.
- "Share" first in the toolbar of the photo page, also for guests when the
  album has a permalink.

### Fixes

- MySQL 8: albums created or arranged by Community Plus could not be opened
  (SQL error near 'ASC', blank page), because the manual order was stored as
  `rank ASC` and MySQL 8 reserves the word rank. It is stored as the core does,
  `` `rank` ASC``; the update to 0.3.1 corrects existing albums.

- Names, titles, descriptions and authors typed by members, and those read
  from uploaded files, can no longer break out of HTML attributes of the
  themes (stored XSS, e.g. in the alt text of an album tile): a straight double
  quote becomes a typographic one. Data for the scripts of the pages is
  escaped so that no text can end a script block.
- Bootstrap Darkroom: in the menu button on phones and tablets the buttons of
  Community Plus show their names, and the line before them goes across. When
  the toolbar does not fit on one line (e.g. an iPad held across with a long
  album path), it folds into the menu button instead of cutting off buttons.
  The open menu covers the photos down to the bottom of the screen and scrolls
  in itself; choosing an entry closes it, and small windows such as "Share"
  and "New sub-album" open below the menu button.
- Bootstrap Darkroom, selection mode on phones and tablets, and with a long
  album path: what does not fit goes to the next line (path, count, actions
  with "Done" at the right) instead of standing one below the other or on
  top of each other.
- Bootstrap Darkroom, list view: a page opened in the list view showed the
  photos in full size, higher than their row, when the theme gives the link of
  the photo a position (ripple effect).
- Photo page: opening a sub-album in the album picker no longer closes it; the
  picker stays open when a phone changes the height of the window while
  scrolling.
- Dragging a photo within the page no longer opens the upload; only files from
  outside the browser do.
- The icons of Community Plus stand on one line with those of Modus and
  Elegant.
- Elegant: the circle on the thumbnails is round again, and the frame of a
  selected photo goes around the photo instead of the whole tile.
- The frame of a selected photo is visible on the photo too; the darkened photo
  covered it (Bootstrap Darkroom, Modus, Elegant).
- Modus: the name menu opens from "Hello …!" only, not from "Logout" and
  "Profile" next to it, right below that line, so the mouse reaches it from the
  name; in the size of that line; closed while the bell of Like & Bravo is open.
- Bootstrap Darkroom, list view: photos stand next to their text again, also
  outside the selection mode; circle and frame sit at the photo and the card.
- After deleting one photo the message says "1 photo deleted from all albums."
- A group with one member shows "1 member" in "Rights" and "View rights".
- The number of members of a group, the "Upload" tooltip and "Album name" are
  translated in the gallery too (the texts were only in the admin language
  files of the core).

### Settings

- Settings page: home albums (location, for whom) and days in the trash.
- Takeover from Community with a preview: user albums become home albums,
  upload permissions become "contribute".
