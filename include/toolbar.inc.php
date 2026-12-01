<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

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
  return '<a href="#" id="'.$id.'" class="nav-link pwg-state-default pwg-button" title="'.htmlspecialchars($label).'" rel="nofollow">'
    .community_plus_icon($icon)
    .'<span class="pwg-button-text d-lg-none ml-2">'.$label.'</span></a>';
}

/**
 * Event handler (loc_end_index): buttons of Community Plus in the toolbar of
 * an album page (KONZEPT.md 12.2), and the empty albums the member may see
 * (11).
 */
function community_plus_index_buttons()
{
  global $page, $template;

  if (!isset($page['section']) or 'categories' != $page['section'])
  {
    return;
  }

  $cat_id = empty($page['category']['id']) ? 0 : (int)$page['category']['id'];
  community_plus_index_empty_albums($cat_id);

  if (0 == $cat_id or in_array($cat_id, community_plus_trash_albums()))
  {
    return;
  }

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
    $template->block_footer_script(null, 'window.communityPlusUpload = '.json_encode(array(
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
        'view' => l10n('View (new photos)'),
        'close' => l10n('Close'),
        'reasons' => array(
          'format' => l10n('file format not supported'),
          'invalid' => l10n('not a readable picture'),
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
    $template->add_index_button(community_plus_toolbar_button('communityPlusNewAlbumButton', 'newalbum', l10n('New sub-album')), BUTTONS_RANK_NEUTRAL);
    $template->func_combine_script(array(
      'id' => 'community_plus_newalbum',
      'load' => 'footer',
      'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/newalbum.js',
      ));
    $template->block_footer_script(null, 'window.communityPlusNewAlbum = '.json_encode(array(
      'ws' => get_root_url().'ws.php?format=json',
      'parentId' => $cat_id,
      'token' => get_pwg_token(),
      'text' => array(
        'title' => l10n('New sub-album in "%s"', strip_tags(trigger_change('render_category_name', $page['category']['name'], 'community_plus_new_album'))),
        'placeholder' => l10n('Album name'),
        'create' => l10n('Create album'),
        'empty' => l10n('The name must not be empty.'),
        'error' => l10n('The album could not be created.'),
        ),
      )).';');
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
    $template->block_footer_script(null, 'window.communityPlusRights = '.json_encode(community_plus_rights_config($cat_id)).';');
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
      'members' => l10n('%d members'),
      'everyMember' => l10n('every member'),
      'already' => l10n('already listed'),
      'hasOwner' => l10n('already owner'),
      'hasFromAbove' => l10n('has %s from above'),
      'noMatch' => l10n('No member and no group found'),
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
