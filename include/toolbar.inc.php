<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

include_once(COMMUNITY_PLUS_PATH . 'include/ws_photos.inc.php');
include_once(COMMUNITY_PLUS_PATH . 'include/sections.inc.php');

/**
 * Inline SVG icons of the gallery (no icon font, CLAUDE.md).
 *
 * @param string $name
 * @param int $size
 * @return string
 */
function community_plus_icon($name, $size=20)
{
  $paths = array(
    'upload' => '<path d="M7 18a4.5 4.5 0 0 1-.6-9 6 6 0 0 1 11.5 1.5A4 4 0 0 1 17 18"/><path d="M12 12v8M9 15l3-3 3 3"/>',
    'rights' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6.5 6.5 0 0 1 3.5 6"/>',
    // an album is a full square (KONZEPT.md 12.2); new sub-album: square with a cut-out plus
    'newalbum' => '<defs><mask id="communityPlusMaskNew"><rect width="24" height="24" fill="#fff"/><path d="M12 8v8M8 12h8" stroke="#000" stroke-width="2.2"/></mask></defs><rect x="4" y="4" width="16" height="16" rx="2" fill="currentColor" stroke="none" mask="url(#communityPlusMaskNew)"/>',
    // placeholder for an album without photos: a picture glyph (mountain and sun)
    'emptyalbum' => '<circle cx="8.5" cy="9" r="1.6"/><path d="M3.5 17.5l5-5 3.5 3.5 2.5-2.5 6 6"/>',
    'select' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 9.8"/>',
    'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
    // add: dashed square over a full square; move: arrow out of the square (12.2)
    'add' => '<defs><mask id="communityPlusMaskAdd"><rect width="24" height="24" fill="#fff"/><rect x="7" y="1" width="16" height="16" fill="#000"/></mask></defs><rect x="2" y="9" width="13" height="13" rx="1.5" fill="currentColor" stroke="none" mask="url(#communityPlusMaskAdd)"/><rect x="9" y="3" width="12" height="12" stroke-dasharray="2.4 2.2" stroke-linecap="butt"/>',
    'move' => '<defs><mask id="communityPlusMaskMove"><rect width="24" height="24" fill="#fff"/><path d="M9 15L21 3" stroke="#000" stroke-width="6"/></mask></defs><rect x="3" y="9" width="12" height="12" rx="1.5" fill="currentColor" stroke="none" mask="url(#communityPlusMaskMove)"/><path d="M9 15L20 4M13.5 4H20v6.5"/>',
    'delete' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/>',
    // remove from this album: dashed circle with a minus, like Lightroom (7.3)
    'remove' => '<circle cx="12" cy="12" r="8.5" stroke-dasharray="3.2 2.6" stroke-linecap="butt"/><path d="M8 12h8"/>',
    'transfer' => '<circle cx="6" cy="7.5" r="3"/><path d="M1 19a5 5 0 0 1 10 0"/><path d="M14 13h8M18 9l4 4-4 4"/>',
    'restore' => '<path d="M4.5 9.5A8 8 0 1 1 4 14"/><path d="M4 4.5v5h5"/>',
    'purge' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/><path d="M10 11l4 5M14 11l-4 5"/>',
    'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
    'chevron' => '<path d="M9 6l6 6-6 6"/>',
    'prev' => '<path d="M15 5l-7 7 7 7"/>',
    'next' => '<path d="M9 5l7 7-7 7"/>',
    'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
    // share: arrow up out of an open box
    'share' => '<path d="M12 3.5v11M8 7.5l4-4 4 4"/><path d="M8.5 10.5H6v10h12v-10h-2.5"/>',
    'x' => '<path d="M7 7l10 10M17 7L7 17"/>',
    // arrange: to the beginning, to the end (12.12)
    'toStart' => '<path d="M5 4h14M12 20V8M7 13l5-5 5 5"/>',
    'toEnd' => '<path d="M5 20h14M12 4v12M7 11l5 5 5-5"/>',
    // gear with eight teeth (admin area)
    'gear' => '<path d="M14.1 4.7L14.3 2.2L16.8 3.3L15.8 5.6L18.4 8.2L20.7 7.2L21.8 9.7L19.3 9.9L19.3 14.1L21.8 14.3L20.7 16.8L18.4 15.8L15.8 18.4L16.8 20.7L14.3 21.8L14.1 19.3L9.9 19.3L9.7 21.8L7.2 20.7L8.2 18.4L5.6 15.8L3.3 16.8L2.2 14.3L4.7 14.1L4.7 9.9L2.2 9.7L3.3 7.2L5.6 8.2L8.2 5.6L7.2 3.3L9.7 2.2L9.9 4.7Z"/><circle cx="12" cy="12" r="3"/>',
    );
  return '<svg class="community-plus-icon" viewBox="0 0 24 24" width="'.$size.'" height="'.$size.'" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    .$paths[$name].'</svg>';
}

/**
 * Toolbar button in the markup both Bootstrap Darkroom and the default theme
 * understand.
 *
 * @param string $id
 * @param string $icon
 * @param string $label
 * @return string
 */
function community_plus_toolbar_button($id, $icon, $label)
{
  global $template;

  // Bootstrap Darkroom: a toolbar too long for one line folds into the menu button
  $template->func_combine_script(array(
    'id' => 'community_plus_fit',
    'load' => 'footer',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/fit.js',
    ));
  return '<a href="#" id="'.$id.'" class="nav-link pwg-state-default pwg-button community-plus-tb" title="'.htmlspecialchars($label).'" rel="nofollow">'
    .community_plus_icon($icon)
    .'<span class="pwg-button-text d-lg-none ml-2">'.$label.'</span></a>';
}

/**
 * Event handler (loc_begin_page_header): the theme as a class of the page,
 * "community-plus-theme-modus". The themes place their icons a little
 * differently; gallery.css aligns the icons of the plugin with them.
 */
function community_plus_theme_class()
{
  global $page, $user;

  if ((defined('IN_ADMIN') and IN_ADMIN) or empty($user['theme']))
  {
    return;
  }
  $page['body_classes'][] = 'community-plus-theme-'.preg_replace('/[^a-z0-9_-]/', '', strtolower($user['theme']));
}

/**
 * Event handler (loc_end_index): buttons of Community Plus in the toolbar of
 * a page (KONZEPT.md 12.2): "Select" first, then upload, new sub-album and
 * rights in an album, "New album" for admins on the home page; the empty
 * albums the member may see (11).
 */
function community_plus_index_buttons()
{
  global $page, $template;

  if (!isset($page['section']))
  {
    return;
  }

  $assets = false;
  $cat_id = ('categories' == $page['section'] and !empty($page['category']['id'])) ? (int)$page['category']['id'] : 0;
  if ('categories' == $page['section'])
  {
    community_plus_index_empty_albums($cat_id);
  }
  if (in_array($page['section'], community_plus_sections()))
  {
    // the calendar of the core does not know these pages; the trash keeps
    // its own order and has its own large view (12.9)
    $template->clear_assign(array('U_MODE_POSTED', 'U_MODE_CREATED'));
    if ('deleted_photos' == $page['section'])
    {
      $template->clear_assign(array('image_orders', 'U_SLIDESHOW'));
    }
    $assets = true;
  }

  if (community_plus_index_selection())
  {
    $assets = true;
  }
  if ($cat_id > 0 and $cat_id != community_plus_storage_album() and community_plus_index_album_buttons($cat_id))
  {
    $assets = true;
  }
  // admins create albums on the home page (12.12)
  if ('categories' == $page['section'] and 0 == $cat_id and empty($page['flat']) and is_admin())
  {
    community_plus_new_album_button(0, l10n('New album'), l10n('New album on the home page'));
    $assets = true;
  }

  if ($assets)
  {
    $template->func_combine_css(array(
      'id' => 'community_plus_gallery',
      'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/css/gallery.css',
      ));
  }
}

/**
 * Upload, new sub-album and rights in the toolbar of an album.
 *
 * @param int $cat_id
 * @return bool whether assets were added
 */
function community_plus_index_album_buttons($cat_id)
{
  global $page, $template;

  $role = community_plus_current_role($cat_id);
  $assets = false;

  if (community_plus_can('upload', $role))
  {
    global $conf;
    $album_name = strip_tags(trigger_change('render_category_name', $page['category']['name'], 'community_plus_upload'));
    $template->add_index_button(community_plus_toolbar_button('communityPlusUploadButton', 'upload', l10n('Upload')), BUTTONS_RANK_NEUTRAL);
    $template->func_combine_script(array(
      'id' => 'community_plus_upload',
      'load' => 'footer',
      'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/upload.js',
      ));
    $template->block_footer_script(null, 'window.communityPlusUpload = '.community_plus_js(array(
      'ws' => get_root_url().'ws.php?format=json',
      'catId' => $cat_id,
      'token' => get_pwg_token(),
      'chunkSize' => 4 * 1024 * 1024,
      'exts' => array_values($conf['picture_ext']),
      'text' => array(
        'drop' => l10n('Drop the photos to upload them to "%s"', $album_name),
        'progress' => l10n('Uploading %d of %d photos …'),
        'cancel' => l10n('Cancel'),
        'leave' => l10n('The upload is not finished yet.'),
        'uploadedOne' => l10n('1 photo uploaded.'),
        'uploadedMany' => l10n('%d photos uploaded.'),
        'addedOne' => l10n('1 photo was already in the gallery and was added to this album.'),
        'addedMany' => l10n('%d photos were already in the gallery and were added to this album.'),
        'skippedOne' => l10n('1 file skipped:'),
        'skippedMany' => l10n('%d files skipped:'),
        'close' => l10n('Close'),
        'reasons' => array(
          'format' => l10n('file format not supported'),
          'invalid' => l10n('not a readable picture'),
          'mismatch' => l10n('file name extension does not match the content'),
          'already_here' => l10n('already in this album'),
          'exists' => l10n('already in the gallery, contribution by %s'),
          'cancelled' => l10n('cancelled'),
          'failed' => l10n('upload failed'),
          ),
        ),
      )).';');
    $assets = true;
  }

  if (community_plus_can('create_subalbum', $role))
  {
    community_plus_new_album_button($cat_id, l10n('New sub-album'),
      l10n('New sub-album in "%s"', strip_tags(trigger_change('render_category_name', $page['category']['name'], 'community_plus_new_album'))));
    $assets = true;
  }

  if (community_plus_share_button($page['category'], $role))
  {
    $assets = true;
  }

  if (community_plus_can('edit_album', $role))
  {
    community_plus_edit_album_button($page['category'], $role);
    $assets = true;
  }

  // "View rights" for members without the symbol "Rights" (14, question 17)
  if (!community_plus_can('manage_rights', $role) and !is_a_guest() and 'generic' != $GLOBALS['user']['status'])
  {
    community_plus_info_button($cat_id, $role);
    $assets = true;
  }

  if (community_plus_can('manage_rights', $role))
  {
    $template->add_index_button(community_plus_toolbar_button('communityPlusRightsButton', 'rights', l10n('Rights')), BUTTONS_RANK_NEUTRAL);
    $template->func_combine_script(array(
      'id' => 'community_plus_rights',
      'load' => 'footer',
      'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/rights.js',
      ));
    $template->block_footer_script(null, 'window.communityPlusRights = '.community_plus_js(community_plus_rights_config($cat_id)).';');
    $assets = true;
  }

  return $assets;
}

/**
 * "Share" (KONZEPT.md 8, 12.10): with a permalink for everyone who sees the
 * album, without one for those who may edit the album; on the photo page
 * the link to the photo in the album.
 *
 * @param array $category 'id', 'name', 'permalink' of the album
 * @param int $role of the current user at the album
 * @param array|null $image 'id', 'file' on the photo page
 * @return bool whether the button was added
 */
function community_plus_share_button($category, $role, $image=null)
{
  global $template;

  $can_create = community_plus_can('edit_album', $role);
  if (empty($category['permalink']) and !$can_create)
  {
    return false;
  }
  $cat = array('id' => (int)$category['id'], 'name' => $category['name'], 'permalink' => $category['permalink']);
  $link = null;
  if (!empty($cat['permalink']))
  {
    $link = $image ? make_picture_url(array('image_id' => (int)$image['id'], 'image_file' => $image['file'], 'category' => $cat))
      : make_index_url(array('category' => $cat));
  }

  $button = community_plus_toolbar_button('communityPlusShareButton', 'share', l10n('Share'));
  if ($image)
  {
    $template->add_picture_button($button, BUTTONS_RANK_NEUTRAL);
  }
  else
  {
    $template->add_index_button($button, BUTTONS_RANK_NEUTRAL);
  }
  $template->func_combine_css(array(
    'id' => 'community_plus_gallery',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/css/gallery.css',
    ));
  $template->func_combine_script(array(
    'id' => 'community_plus_share',
    'load' => 'footer',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/share.js',
    ));
  $template->block_footer_script(null, 'window.communityPlusShare = '.community_plus_js(array(
    'ws' => get_root_url().'ws.php?format=json',
    'token' => get_pwg_token(),
    'catId' => $cat['id'],
    'imageId' => $image ? (int)$image['id'] : 0,
    'link' => $link,
    'base' => community_plus_permalink_base($cat),
    'text' => array(
      'title' => l10n('Link for this album'),
      'create' => l10n('Create and copy link'),
      'copied' => l10n('Link copied'),
      'created' => l10n('Link created and copied'),
      'copyBy' => l10n('Copy the link:'),
      'taken' => l10n('Already taken. Suggestion:'),
      'digits' => l10n('Must not start with digits followed by "-".'),
      'empty' => l10n('The name must not be empty.'),
      'error' => l10n('The link could not be created.'),
      'close' => l10n('Close'),
      ),
    )).';');
  return true;
}

/**
 * Address of an album up to its permalink, shortened: "…/index.php?/category/".
 *
 * @param array $category 'id', 'name'
 * @return string
 */
function community_plus_permalink_base($category)
{
  $url = make_index_url(array('category' => array('id' => (int)$category['id'], 'name' => $category['name'], 'permalink' => 'communityplusmark')));
  return preg_replace('#^(\./)?#', '…/', substr($url, 0, strpos($url, 'communityplusmark')));
}

/**
 * "Edit album" (12.12): the pencil opens the side panel (js/album.js); in a
 * flat list of sub-albums the photos cannot be arranged.
 *
 * @param array $category 'id', 'name', 'permalink'
 * @param int $role
 */
function community_plus_edit_album_button($category, $role)
{
  global $page, $template;

  $template->add_index_button(community_plus_toolbar_button('communityPlusEditAlbumButton', 'edit', l10n('Edit album')), BUTTONS_RANK_NEUTRAL);
  $template->func_combine_script(array(
    'id' => 'community_plus_album',
    'load' => 'footer',
    'require' => 'community_plus_share',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/album.js',
    ));
  if (empty($page['flat']))
  {
    $template->func_combine_script(array(
      'id' => 'community_plus_arrange',
      'load' => 'footer',
      'require' => 'community_plus_album',
      'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/arrange.js',
      ));
  }
  $icons = array();
  foreach (array('close', 'gear', 'emptyalbum', 'move', 'delete', 'chevron', 'search', 'toStart', 'toEnd') as $name)
  {
    $icons[$name] = community_plus_icon($name);
  }
  $template->block_footer_script(null, 'window.communityPlusAlbum = '.community_plus_js(array(
    'ws' => get_root_url().'ws.php?format=json',
    'token' => get_pwg_token(),
    'catId' => (int)$category['id'],
    'base' => community_plus_permalink_base($category),
    'canArrange' => empty($page['flat']),
    'icons' => $icons,
    'text' => array(
      'editAlbum' => l10n('Edit album'),
      'homeName' => l10n('A personal album has the name of its member. Only an admin can change it.'),
      'title' => l10n('Title'),
      'description' => l10n('Description'),
      'cover' => l10n('Album photo'),
      'change' => l10n('Change'),
      'coverFor' => l10n('Album photo for "%s"'),
      'from' => l10n('From'),
      'fromAll' => l10n('this album and its sub-albums'),
      'fromThis' => l10n('only this album'),
      'noPhotos' => l10n('There are no photos here yet.'),
      'order' => l10n('Order of the photos'),
      'order_manual' => l10n('Manual'),
      'order_date_asc' => l10n('Date of capture, old → new'),
      'order_date_desc' => l10n('Date of capture, new → old'),
      'order_title' => l10n('Title, A → Z'),
      'order_added' => l10n('Added to the gallery, new → old'),
      'order_default' => l10n('As set for the gallery'),
      'order_other' => l10n('Set by an admin'),
      'arrange' => l10n('Arrange'),
      'arrangeHint' => l10n('Drag the photos to where you want them'),
      'selectedN' => l10n('%d selected'),
      'clearSel' => l10n('Clear selection'),
      'toStart' => l10n('To the beginning'),
      'toEnd' => l10n('To the end'),
      'done' => l10n('Done'),
      'orderChanged' => l10n('Order changed'),
      'permalink' => l10n('Permalink'),
      'permOld' => l10n('Old links keep working when you change it.'),
      'permNone' => l10n('No permalink yet.'),
      'permRemove' => l10n('An empty field removes the permalink. Old links keep working.'),
      'taken' => l10n('Already taken. Suggestion:'),
      'digits' => l10n('Must not start with digits followed by "-".'),
      'moveAlbum' => l10n('Move …'),
      'deleteAlbum' => l10n('Delete album …'),
      'adminArea' => l10n('Open in the admin area'),
      'saved' => l10n('Saved'),
      'notSaved' => l10n('Could not be saved.'),
      'error' => l10n('The action could not be carried out.'),
      'undo' => l10n('Undo'),
      'close' => l10n('Close'),
      'cancel' => l10n('Cancel'),
      // move (12.12), with the texts of the album picker (12.4)
      'moveTo' => l10n('Move "%s" to …'),
      'searchAlbum' => l10n('Search album …'),
      'recent' => l10n('Recent'),
      'allAlbums' => l10n('All albums'),
      'yourAlbum' => l10n('your album'),
      'noAlbum' => l10n('No matching album'),
      'noTarget' => l10n('There is no album you may move it to.'),
      'expand' => l10n('Expand'),
      'topLevel' => l10n('Top level'),
      'moveRights' => l10n('The rights the album takes over from above change:'),
      'group' => l10n('group'),
      'you' => l10n('(you)'),
      'movePrivate' => l10n('The album becomes private: only members an admin has given access to will see it.'),
      'moveLocked' => l10n('The album will then lie in a locked album: only admins will see it.'),
      'moveQuestion' => l10n('Move "%s" to "%s"?'),
      'moveButton' => l10n('Move'),
      'moved' => l10n('"%s" moved to "%s".'),
      // delete (7.6)
      'deleteQuestion' => l10n('Delete "%s"?'),
      'deleteHomes' => l10n('This album contains the personal albums of members, so it cannot be deleted.'),
      'deleteOnly' => l10n('The album will be deleted.'),
      'deleteSub1' => l10n('The album and its sub-album will be deleted.'),
      'deleteSubN' => l10n('The album and its %d sub-albums will be deleted.'),
      'deleteEmpty' => l10n('It contains no photos.'),
      'deleteElsewhere1' => l10n('1 photo stays in other albums.'),
      'deleteElsewhereN' => l10n('%d photos stay in other albums.'),
      'deleteLoose1' => l10n('1 photo will then lie only in "My photos" of its contributor.'),
      'deleteLooseN' => l10n('%d photos will then lie only in "My photos" of their contributors.'),
      'deleteFinal' => l10n('This cannot be undone.'),
      'deleteButton' => l10n('Delete album'),
      'deleted' => l10n('"%s" deleted.'),
      ),
    )).';');
}

/**
 * "View rights": who has which rights at the album, read only (KONZEPT.md 14,
 * question 17), for members without the symbol "Rights"; the same symbol.
 *
 * @param int $cat_id
 * @param int $role
 */
function community_plus_info_button($cat_id, $role)
{
  global $template;

  // the symbol of "Rights", read only (question 17)
  $template->add_index_button(community_plus_toolbar_button('communityPlusInfoButton', 'rights', l10n('View rights')), BUTTONS_RANK_NEUTRAL);
  $template->func_combine_script(array(
    'id' => 'community_plus_info',
    'load' => 'footer',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/info.js',
    ));
  $template->block_footer_script(null, 'window.communityPlusInfo = '.community_plus_js(array(
    'ws' => get_root_url().'ws.php?format=json',
    'catId' => (int)$cat_id,
    'chev' => community_plus_icon('chevron', 14),
    'roles' => array(
      1 => array('name' => l10n('Contribute (role)'), 'text' => l10n('Upload photos, create sub-albums, edit and delete own contributions')),
      2 => array('name' => l10n('Edit (role)'), 'text' => l10n('Also change title, description, author and tags of photos by others')),
      3 => array('name' => l10n('Manage (role)'), 'text' => l10n('Also edit the album, add and delete photos by others')),
      4 => array('name' => l10n('Owner (role)'), 'text' => l10n('Also move and delete the album, give rights')),
      ),
    'text' => array(
      'title' => l10n('Rights for "%s"'),
      'mine' => l10n('You: %s'),
      'none' => l10n('You may look at the photos here, but not change anything.'),
      'gives' => l10n('Gives the rights'),
      'admin' => l10n('Rights are given here by an admin.'),
      'from' => l10n('From "%s"'),
      'memberOne' => l10n('1 member'),
      'members' => l10n('%d members'),
      'you' => l10n('(you)'),
      'belongs' => l10n('you belong to it'),
      'showMembers' => l10n('Show members'),
      'error' => l10n('The action could not be carried out.'),
      'close' => l10n('Close'),
      ),
    )).';');
}

/**
 * "New sub-album" in an album, "New album" on the home page (12.12).
 *
 * @param int $parent_id 0 for the home page
 * @param string $label
 * @param string $title title of the small window
 */
function community_plus_new_album_button($parent_id, $label, $title)
{
  global $template;

  $template->add_index_button(community_plus_toolbar_button('communityPlusNewAlbumButton', 'newalbum', $label), BUTTONS_RANK_NEUTRAL);
  $template->func_combine_script(array(
    'id' => 'community_plus_newalbum',
    'load' => 'footer',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/newalbum.js',
    ));
  $template->block_footer_script(null, 'window.communityPlusNewAlbum = '.community_plus_js(array(
    'ws' => get_root_url().'ws.php?format=json',
    'parentId' => (int)$parent_id,
    'token' => get_pwg_token(),
    'text' => array(
      'title' => $title,
      'placeholder' => l10n('Album name'),
      'create' => l10n('Create album'),
      'empty' => l10n('The name must not be empty.'),
      'error' => l10n('The album could not be created.'),
      ),
    )).';');
}

/**
 * "Select" and the data of the selection mode (KONZEPT.md 12.3): every photo
 * of the page, also those not loaded yet, with what the user may do with it.
 * In an album: add, move, remove, delete, hand over; in "Meine Fotos",
 * "Alle Fotos", search results and other lists: add, delete, hand over; in
 * the trash: restore and delete for good (12.9).
 *
 * @return bool whether assets were added
 */
function community_plus_index_selection()
{
  global $page, $template, $user, $conf;

  if (is_a_guest() or 'generic' == $user['status'])
  {
    return false;
  }

  $cat_id = ('categories' == $page['section'] and !empty($page['category']['id'])) ? (int)$page['category']['id'] : 0;
  if (empty($page['items']))
  {
    // no "Select", but the message after the last photo left the page
    $template->func_combine_script(array(
      'id' => 'community_plus_select',
      'load' => 'footer',
      'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/select.js',
      ));
    $template->block_footer_script(null, 'window.communityPlusSelect = '.community_plus_js(array(
      'ws' => get_root_url().'ws.php?format=json',
      'token' => get_pwg_token(),
      'context' => 'empty',
      'ids' => array(),
      'own' => array(),
      'icons' => array(),
      'text' => community_plus_selection_texts(),
      )).';');
    return true;
  }
  if ('deleted_photos' == $page['section'])
  {
    $context = 'trash';
  }
  elseif (in_array($page['section'], array('my_photos', 'all_photos')))
  {
    $context = 'mine';
  }
  elseif ($cat_id and empty($page['flat']))
  {
    $context = 'album';
  }
  else
  {
    $context = 'other';
  }

  $ids = array_values(array_map('intval', $page['items']));
  $own = array();
  foreach (array_chunk($ids, 2000) as $chunk)
  {
    $query = '
SELECT id
  FROM '.IMAGES_TABLE.'
  WHERE added_by = '.(int)$user['id'].'
    AND id IN ('.implode(',', $chunk).')
;';
    $own = array_merge($own, array_map('intval', query2array($query, null, 'id')));
  }

  $config = array(
    'ws' => get_root_url().'ws.php?format=json',
    'token' => get_pwg_token(),
    'context' => $context,
    'catId' => 'album' == $context ? $cat_id : 0,
    'catName' => 'album' == $context ? community_plus_plain_name($page['category']['name']) : '',
    'role' => 'album' == $context ? community_plus_current_role($cat_id) : 0,
    'admin' => is_admin(),
    'trashDays' => (int)$conf['community_plus']['trash_days'],
    'ids' => $ids,
    'own' => $own,
    // own photos deleting reaches; a photo only in albums where the user may
    // not contribute stays out (7.4)
    'deletable' => is_admin() ? array() : array_keys(community_plus_delete_reach($own, false)),
    'icons' => array(),
    'text' => community_plus_selection_texts(),
    );
  foreach (array('select', 'close', 'add', 'move', 'remove', 'delete', 'transfer', 'restore', 'purge', 'search', 'chevron', 'emptyalbum', 'prev', 'next') as $name)
  {
    $config['icons'][$name] = community_plus_icon($name);
  }

  if ('trash' == $context)
  {
    community_plus_trash_view_data($ids, $config);
  }
  elseif ('mine' == $context)
  {
    // "ohne Album" below photos in no album (7.2)
    $albums = community_plus_photo_albums($ids);
    $config['labels'] = array();
    foreach ($ids as $id)
    {
      if (!isset($albums[$id]))
      {
        $config['labels'][$id] = l10n('without album');
      }
    }
  }

  $template->add_index_button(community_plus_toolbar_button('communityPlusSelectButton', 'select', l10n('Select')), BUTTONS_RANK_NEUTRAL);
  community_plus_album_picker_script();
  $template->func_combine_script(array(
    'id' => 'community_plus_select',
    'load' => 'footer',
    'require' => 'community_plus_albumpicker',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/select.js',
    ));
  $template->block_footer_script(null, 'window.communityPlusSelect = '.community_plus_js($config).';');
  return true;
}

/**
 * The album picker shared by the selection mode and the photo page (12.4).
 */
function community_plus_album_picker_script()
{
  global $template;
  $template->func_combine_script(array(
    'id' => 'community_plus_albumpicker',
    'load' => 'footer',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/albumpicker.js',
    ));
}

/**
 * Labels and large view of the trash (KONZEPT.md 12.9): "aus „A“ und „B“ ·
 * noch 27 Tage", in the trash of an admin with the contributor first.
 *
 * @param int[] $ids
 * @param array $config the configuration of the selection mode
 */
function community_plus_trash_view_data($ids, &$config)
{
  global $user, $conf;

  $days = $conf['community_plus']['trash_days'];
  $entries = community_plus_trash_entries($user['id'], $ids);
  list($now) = pwg_db_fetch_row(pwg_query('SELECT UNIX_TIMESTAMP();'));

  $query = '
SELECT id, file, name, path, representative_ext, width, height, rotation, added_by
  FROM '.IMAGES_TABLE.'
  WHERE id IN ('.implode(',', array_map('intval', $ids)).')
;';
  $rows = query2array($query, 'id');
  $names = community_plus_user_names(array_map(function ($r) { return $r['added_by']; }, $rows));

  $config['labels'] = array();
  $config['photos'] = array();
  foreach ($ids as $id)
  {
    if (!isset($entries[$id], $rows[$id]))
    {
      continue;
    }
    $left = community_plus_trash_days_left($entries[$id]['deleted_ts'], (int)$now, $days);
    $when = 0 == $left ? l10n('deleted today') : (1 == $left ? l10n('1 day left') : l10n('%d days left', $left));
    $from = array();
    foreach ($entries[$id]['albums'] as $album)
    {
      $from[] = l10n('"%s"', community_plus_plain_name($album['cat_name']));
    }
    $parts = array();
    if ((int)$rows[$id]['added_by'] != (int)$user['id'])
    {
      $parts[] = l10n('Contribution by %s', isset($names[$rows[$id]['added_by']]) ? $names[$rows[$id]['added_by']] : '?');
    }
    $parts[] = empty($from) ? l10n('without album') : l10n('from %s', community_plus_join_names($from));
    $parts[] = $when;
    $config['labels'][$id] = implode(' · ', $parts);

    $title = trim((string)$rows[$id]['name']);
    $config['photos'][$id] = array(
      'src' => DerivativeImage::url(IMG_LARGE, $rows[$id]),
      'title' => '' === $title ? get_name_from_file($rows[$id]['file']) : community_plus_plain_name($title),
      );
  }
}

/**
 * „A“, „B“ und „C“.
 *
 * @param string[] $names already quoted
 * @return string
 */
function community_plus_join_names($names)
{
  if (count($names) < 2)
  {
    return implode('', $names);
  }
  $last = array_pop($names);
  return l10n('%s and %s', implode(', ', $names), $last);
}

/**
 * Texts of the selection mode.
 *
 * @return array
 */
function community_plus_selection_texts()
{
  return array(
    'select' => l10n('Select'),
    'done' => l10n('Done'),
    'countOf' => l10n('%d of %d selected'),
    'selectAll' => l10n('Select all'),
    'selectNone' => l10n('Clear selection'),
    'add' => l10n('Add to album'),
    'move' => l10n('Move to album'),
    'remove' => l10n('Remove from album'),
    'delete' => l10n('Delete'),
    'transfer' => l10n('Hand over to member'),
    'restore' => l10n('Restore'),
    'purge' => l10n('Delete for good'),
    'searchAlbum' => l10n('Search album …'),
    'searchMember' => l10n('Search member …'),
    'recent' => l10n('Recent'),
    'allAlbums' => l10n('All albums'),
    'yourAlbum' => l10n('your album'),
    'noAlbum' => l10n('No matching album'),
    'noTarget' => l10n('There is no album you may put this selection in.'),
    'noMember' => l10n('No member found'),
    'expand' => l10n('Expand'),
    'cancel' => l10n('Cancel'),
    'close' => l10n('Close'),
    'open' => l10n('Open'),
    'undo' => l10n('Undo'),
    'prev' => l10n('Previous photo'),
    'next' => l10n('Next photo'),
    'error' => l10n('The action could not be carried out.'),
    'photo1' => l10n('1 photo'),
    'photoN' => l10n('%d photos'),
    // partial selection (12.3)
    'partialTitle' => array(
      'add' => l10n('Add only %d of %d photos?'),
      'move' => l10n('Move only %d of %d photos?'),
      'remove' => l10n('Remove only %d of %d photos?'),
      'delete' => l10n('Delete only %d of %d photos?'),
      'transfer' => l10n('Hand over only %d of %d photos?'),
      ),
    'partialOthers1' => l10n('1 photo is a contribution by another member.'),
    'partialOthersN' => l10n('%d photos are contributions by other members.'),
    'partialLocked1' => l10n('1 photo lies only in albums you may not delete photos from.'),
    'partialLockedN' => l10n('%d photos lie only in albums you may not delete photos from.'),
    'partialWhy1' => array(
      'add' => l10n('You may not add it to "%s".'),
      'move' => l10n('You may not move it to "%s".'),
      'remove' => l10n('You may not remove it from this album.'),
      'delete' => l10n('You may not delete it.'),
      'deleteRemove' => l10n('You can only remove it from the album.'),
      'transfer' => l10n('Only admins may hand it over.'),
      ),
    'partialWhyN' => array(
      'add' => l10n('You may not add them to "%s".'),
      'move' => l10n('You may not move them to "%s".'),
      'remove' => l10n('You may not remove them from this album.'),
      'delete' => l10n('You may not delete them.'),
      'deleteRemove' => l10n('You can only remove them from the album.'),
      'transfer' => l10n('Only admins may hand them over.'),
      ),
    'partialButton' => array(
      'add' => l10n('Add %s'),
      'move' => l10n('Move %s'),
      'remove' => l10n('Remove %s'),
      'delete' => l10n('Delete %s'),
      'transfer' => l10n('Hand over %s'),
      ),
    // results
    'added' => l10n('%s added to "%s".'),
    'alreadyOne' => l10n('1 photo was already there.'),
    'alreadyMany' => l10n('%d photos were already there.'),
    'allThereOne' => l10n('The photo is already in "%s".'),
    'allThereMany' => l10n('All %d photos are already in "%s".'),
    'moved' => l10n('%s moved to "%s".'),
    'transferred' => l10n('%s handed over to %s.'),
    // remove from this album (7.3)
    'removed' => l10n('%s removed from "%s".'),
    'looseOwn1' => l10n('It lies in no other album, you find it in "My photos".'),
    'looseOther1' => l10n('It lies in no other album and stays in "My photos" of %s.'),
    'looseSomeOwn1' => l10n('1 of them lies in no other album, you find it in "My photos".'),
    'looseSomeOther1' => l10n('1 of them lies in no other album and stays in "My photos" of %s.'),
    'looseSomeOwnN' => l10n('%d of them lie in no other album, you find them in "My photos".'),
    'looseSomeOtherN' => l10n('%d of them lie in no other album and stay in "My photos" of their contributors.'),
    // delete (7.4): from all albums, kept in the trash for the days of the settings
    'deletedAll1' => l10n('1 photo deleted from all albums.'),
    'deletedAllN' => l10n('%d photos deleted from all albums.'),
    'deletedMine1' => l10n('1 photo deleted from your albums.'),
    'deletedMineN' => l10n('%d photos deleted from your albums.'),
    'copies1' => l10n('1 copy stays in an album you may not delete photos from.'),
    'copiesN' => l10n('%d copies stay in albums you may not delete photos from.'),
    'kept1' => l10n('It stays in "Deleted photos" for %d days.'),
    'keptN' => l10n('They stay in "Deleted photos" for %d days.'),
    'keptCopies' => l10n('Deleted photos stay in "Deleted photos" for %d days.'),
    'notDeleted1' => l10n('The photo could not be deleted.'),
    'notDeletedN' => l10n('The photos could not be deleted.'),
    // restore (7.5, 12.9)
    'restoredOwn1' => l10n('Photo restored. You find it in "My photos" and in the albums it lay in before.'),
    'restoredOwnN' => l10n('%d photos restored. You find them in "My photos" and in the albums they lay in before.'),
    'restoredLoose1' => l10n('Photo restored. You find it in "My photos".'),
    'restoredLooseN' => l10n('%d photos restored. You find them in "My photos".'),
    'restoredTo' => l10n('%s restored and put back into "%s".'),
    'restoredMany' => l10n('%s restored and put back into %d albums.'),
    'restored' => l10n('%s restored.'),
    'gone' => l10n('%s no longer exists.'),
    'norole' => l10n('You no longer have a role in %s.'),
    'quote' => l10n('"%s"'),
    'and' => l10n('%s and %s'),
    // hand over to a member who cannot see the photos (12.7)
    'hiddenTitleOne' => l10n('%s cannot see this photo'),
    'hiddenTitleAll' => l10n('%s cannot see these %d photos'),
    'hiddenTitleSome' => l10n('%s cannot see %d of these photos'),
    'hiddenText' => l10n('They lie only in albums %1$s may not open. Afterwards they would be contributions by %1$s, but %1$s would not find them.'),
    'hiddenText1' => l10n('It lies only in albums %1$s may not open. Afterwards it would be a contribution by %1$s, but %1$s would not find it.'),
    'hiddenButton' => l10n('Hand over anyway'),
    // delete for good (12.9)
    'purgeTitleOne' => l10n('Delete photo for good?'),
    'purgeTitleMany' => l10n('Delete %d photos for good?'),
    'purgeNoRestore' => l10n('You cannot restore them afterwards.'),
    'purgeAllStay' => l10n('They stay in the other albums they lie in.'),
    'purgeAllGo' => l10n('They will be deleted from the gallery.'),
    'purgeSome' => l10n('%d of them will be deleted from the gallery, the other %d stay in the other albums they lie in.'),
    'purgeSome1' => l10n('%d of them will be deleted from the gallery, the other one stays in the other albums it lies in.'),
    'purgeOne' => l10n('1 of them will be deleted from the gallery, the other %d stay in the other albums they lie in.'),
    'purgeOne1' => l10n('1 of them will be deleted from the gallery, the other one stays in the other albums it lies in.'),
    'purgeNoRestore1' => l10n('You cannot restore it afterwards.'),
    'purgeAllStay1' => l10n('It stays in the other albums it lies in.'),
    'purgeAllGo1' => l10n('It will be deleted from the gallery.'),
    'purged' => l10n('%s deleted for good.'),
    );
}

/**
 * Configuration and texts of the rights dialog (KONZEPT.md 12.8).
 *
 * @param int $cat_id
 * @return array
 */
function community_plus_rights_config($cat_id)
{
  return array(
    'ws' => get_root_url().'ws.php?format=json',
    'catId' => $cat_id,
    'token' => get_pwg_token(),
    'roles' => array(
      1 => array('name' => l10n('Contribute (role)'), 'text' => l10n('Upload photos, create sub-albums, edit and delete own contributions')),
      2 => array('name' => l10n('Edit (role)'), 'text' => l10n('Also change title, description, author and tags of photos by others')),
      3 => array('name' => l10n('Manage (role)'), 'text' => l10n('Also edit the album, add and delete photos by others')),
      4 => array('name' => l10n('Owner (role)'), 'text' => l10n('Also move and delete the album, give rights')),
      ),
    'text' => array(
      'title' => l10n('Rights for "%s"'),
      'search' => l10n('Add member or group …'),
      'from' => l10n('From "%s"'),
      'remove' => l10n('Remove'),
      'done' => l10n('Done'),
      'close' => l10n('Close'),
      'saved' => l10n('Saved'),
      'you' => l10n('(you)'),
      'memberOne' => l10n('1 member'),
      'members' => l10n('%d members'),
      'belongs' => l10n('you belong to it'),
      'showMembers' => l10n('Show members'),
      'everyMember' => l10n('every member'),
      'already' => l10n('already listed'),
      'hasOwner' => l10n('already owner'),
      'hasFromAbove' => l10n('has %s from above'),
      'noMatch' => l10n('No member and no group found'),
      'showList' => l10n('Show list'),
      'groups' => l10n('Groups (list)'),
      'people' => l10n('Members (list)'),
      'notSeen' => l10n('Does not see the album.'),
      'groupNotSeen' => l10n('The group does not see the album.'),
      'allNotSeen' => l10n('Not all members see the album.'),
      'onlyAdmin' => l10n('Only an admin can grant access.'),
      'adminHint' => l10n('Grant access in the administration, album › permissions.'),
      'protected' => l10n('You are owner here only through this entry. Another owner or an admin can change it.'),
      'inheritedHint' => l10n('Has %s from "%s"; lower roles have no effect here.'),
      'empty' => l10n('Nobody has a role in this album yet.'),
      'error' => l10n('The change could not be saved.'),
      ),
    );
}

/**
 * Empty sub-albums of the album shown, which the core leaves out of the
 * album tiles (the themes need a picture for a tile). Community Plus adds
 * them after the tiles, as a small list of its own (KONZEPT.md 11).
 *
 * @param int $parent_id 0 for the top level
 */
function community_plus_index_empty_albums($parent_id)
{
  global $template, $community_plus_empty_albums;

  if (empty($community_plus_empty_albums))
  {
    return;
  }

  $items = array();
  foreach (community_plus_albums($community_plus_empty_albums) as $album)
  {
    if ((int)$album['id_uppercat'] != $parent_id)
    {
      continue;
    }
    $name = trigger_change('render_category_name', $album['name'], 'subcatify_category_name');
    $url = make_index_url(array('category' => array('id' => $album['id'], 'name' => $album['name'], 'permalink' => $album['permalink'])));
    $items[$name.'#'.$album['id']] = '<a class="community-plus-empty-album" href="'.$url.'">'
      .'<span class="community-plus-empty-box">'.community_plus_icon('emptyalbum', 26).'</span>'
      .'<span class="community-plus-empty-name">'.$name.'</span>'
      .'<span class="community-plus-empty-sub">'.l10n('empty').'</span></a>';
  }
  if (empty($items))
  {
    return;
  }
  uksort($items, 'strnatcasecmp');

  $html = '<div class="community-plus-empty-albums" aria-label="'.htmlspecialchars(l10n('Empty albums')).'">'.implode('', $items).'</div>';
  $categories = $template->get_template_vars('CATEGORIES');
  $template->assign('CATEGORIES', (empty($categories) ? '' : $categories).$html);

  $template->func_combine_css(array(
    'id' => 'community_plus_gallery',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/css/gallery.css',
    ));
}
