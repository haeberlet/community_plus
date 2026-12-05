<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Web service of the album as a whole (milestone 5, KONZEPT.md 8, 12.10,
 * 12.12): permalinks for "Share".
 */

/**
 * Registers the methods (called from community_plus_ws_add_methods).
 *
 * @param PwgServer $service
 */
function community_plus_ws_album_methods(&$service)
{
  $service->addMethod('communityPlus.album.permalink.check', 'community_plus_ws_permalink_check',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      'permalink' => array('default' => null, 'flags' => WS_PARAM_OPTIONAL),
      ),
    'Checks a permalink for an album and suggests a free one; without "permalink" the suggestion from the album name. Needs "edit album".');

  $service->addMethod('communityPlus.album.permalink.set', 'community_plus_ws_permalink_set',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      'permalink' => array('info' => 'empty removes the permalink'),
      'image_id' => array('type' => WS_TYPE_ID, 'default' => null, 'flags' => WS_PARAM_OPTIONAL, 'info' => 'also return the link to this photo in the album'),
      'pwg_token' => array(),
      ),
    'Sets or removes the permalink of an album; the old one keeps working. Needs "edit album".',
    null, array('post_only' => true));

  $service->addMethod('communityPlus.album.get', 'community_plus_ws_album_get',
    array('cat_id' => array('type' => WS_TYPE_ID)),
    'Fields of the side panel "Edit album": title, description, album photo, order of the photos, permalink, and whether the album may be moved and deleted. Needs "edit album".');

  $service->addMethod('communityPlus.album.update', 'community_plus_ws_album_update',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      'name' => array('default' => null, 'flags' => WS_PARAM_OPTIONAL),
      'comment' => array('default' => null, 'flags' => WS_PARAM_OPTIONAL),
      'order' => array('default' => null, 'flags' => WS_PARAM_OPTIONAL, 'info' => implode(', ', array_keys(community_plus_album_orders()))),
      'pwg_token' => array(),
      ),
    'Saves title, description or order of the photos of an album. Needs "edit album".',
    null, array('post_only' => true));

  $service->addMethod('communityPlus.album.photos', 'community_plus_ws_album_photos',
    array('cat_id' => array('type' => WS_TYPE_ID)),
    'All photos of an album in its current order, for "Arrange". Needs "edit album".');

  $service->addMethod('communityPlus.album.ranks.set', 'community_plus_ws_album_ranks_set',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      'image_ids' => array('flags' => WS_PARAM_FORCE_ARRAY, 'type' => WS_TYPE_ID, 'info' => 'all photos of the album in the new order'),
      'pwg_token' => array(),
      ),
    'Sets the manual order of the photos of an album. Needs "edit album".',
    null, array('post_only' => true));

  $service->addMethod('communityPlus.album.move', 'community_plus_ws_album_move',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      'parent_id' => array('type' => WS_TYPE_INT | WS_TYPE_POSITIVE, 'info' => '0 for the top level (admins only)'),
      'confirm' => array('type' => WS_TYPE_BOOL, 'default' => false, 'info' => 'false: only report what changes, if anything does'),
      'pwg_token' => array(),
      ),
    'Moves an album with its sub-albums. Owners only; not a home album. Without "confirm" it reports changes of inherited rights and of visibility instead of moving.',
    null, array('post_only' => true));

  $service->addMethod('communityPlus.album.delete', 'community_plus_ws_album_delete',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      'confirm' => array('type' => WS_TYPE_BOOL, 'default' => false, 'info' => 'false: only report what would happen'),
      'pwg_token' => array(),
      ),
    'Deletes an album with its sub-albums; the photos stay in their other albums and in "My photos" of their contributors. Owners only; not a home album.',
    null, array('post_only' => true));

  $service->addMethod('communityPlus.album.info', 'community_plus_ws_album_info',
    array('cat_id' => array('type' => WS_TYPE_ID)),
    'Who has which rights at an album, for "View rights": owners first, with the album an entry comes from, and the rights of the current user. For members who see the album.');

  $service->addMethod('communityPlus.album.covers', 'community_plus_ws_album_covers',
    array('cat_id' => array('type' => WS_TYPE_ID)),
    'Photos of an album and its sub-albums to choose the album photo from. Needs "edit album".');

  $service->addMethod('communityPlus.album.cover.set', 'community_plus_ws_album_cover_set',
    array(
      'cat_id' => array('type' => WS_TYPE_ID),
      'image_id' => array('type' => WS_TYPE_ID),
      'pwg_token' => array(),
      ),
    'Sets the album photo, a photo of the album or of one of its sub-albums. Needs "edit album".',
    null, array('post_only' => true));
}

/**
 * The album, when the current user sees it and may do the task there.
 *
 * @param int $cat_id
 * @param string $task
 * @return array|PwgError album row (community_plus_albums())
 */
function community_plus_ws_album_context($cat_id, $task)
{
  global $user;

  $albums = community_plus_albums(array($cat_id));
  $forbidden = array_map('intval', explode(',', $user['forbidden_categories']));
  if (!isset($albums[$cat_id]) or $cat_id == community_plus_storage_album() or in_array($cat_id, $forbidden))
  {
    return new PwgError(404, 'Invalid album');
  }
  if (!community_plus_can($task, community_plus_current_role($cat_id)))
  {
    return new PwgError(403, 'Access denied');
  }
  return $albums[$cat_id];
}

/**
 * Whether another album uses a permalink now or used it before (the core
 * refuses both, admin/include/functions_permalinks.php).
 *
 * @param string $permalink cleaned
 * @param int $cat_id the album that wants it
 * @return bool
 */
function community_plus_permalink_taken($permalink, $cat_id)
{
  $p = pwg_db_real_escape_string($permalink);
  $query = '
SELECT id FROM '.CATEGORIES_TABLE.'
  WHERE permalink = \''.$p.'\' AND id != '.(int)$cat_id.'
UNION
SELECT c.id FROM '.OLD_PERMALINKS_TABLE.' AS op INNER JOIN '.CATEGORIES_TABLE.' AS c ON c.id = op.cat_id
  WHERE op.permalink = \''.$p.'\' AND op.cat_id != '.(int)$cat_id.'
LIMIT 1
;';
  return count(query2array($query)) > 0;
}

/**
 * Free permalink for an album: the wanted one or the one from its name,
 * else with the parent appended, else with a number (KONZEPT.md 8).
 *
 * @param array $album row of community_plus_albums()
 * @param string|null $wanted cleaned and valid, null for the album name
 * @return string
 */
function community_plus_permalink_suggestion($album, $wanted=null)
{
  if (null === $wanted)
  {
    $wanted = community_plus_permalink_from_name(community_plus_plain_name($album['name']));
  }
  $parent = '';
  if (!empty($album['id_uppercat']))
  {
    $up = community_plus_albums(array((int)$album['id_uppercat']));
    if (isset($up[$album['id_uppercat']]))
    {
      $up = $up[$album['id_uppercat']];
      $parent = !empty($up['permalink']) ? community_plus_permalink_clean($up['permalink'])
        : community_plus_permalink_from_name(community_plus_plain_name($up['name']));
    }
  }
  $cat_id = (int)$album['id'];
  return community_plus_permalink_free($wanted, $parent, function ($p) use ($cat_id) {
    return community_plus_permalink_taken($p, $cat_id);
  });
}

/**
 * API method
 */
function community_plus_ws_permalink_check($params, &$service)
{
  if ($error = community_plus_ws_guard(array()))
  {
    return $error;
  }
  $album = community_plus_ws_album_context((int)$params['cat_id'], 'edit_album');
  if ($album instanceof PwgError)
  {
    return $album;
  }
  if (null === $params['permalink'])
  {
    return array('suggestion' => community_plus_permalink_suggestion($album));
  }

  $permalink = community_plus_permalink_clean(stripslashes($params['permalink']));
  $valid = community_plus_permalink_valid($permalink);
  $taken = ($valid and community_plus_permalink_taken($permalink, $album['id']));
  return array(
    'permalink' => $permalink,
    'valid' => $valid,
    'taken' => $taken,
    'suggestion' => $taken ? community_plus_permalink_suggestion($album, $permalink) : null,
    );
}

/**
 * API method
 */
function community_plus_ws_permalink_set($params, &$service)
{
  global $page;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $album = community_plus_ws_album_context($cat_id, 'edit_album');
  if ($album instanceof PwgError)
  {
    return $album;
  }
  $image = null;
  if (!empty($params['image_id']))
  {
    $photos = community_plus_visible_photos(array((int)$params['image_id']));
    if (!isset($photos[$params['image_id']]) or !in_array($cat_id, $photos[$params['image_id']]['albums']))
    {
      return new PwgError(404, 'Invalid photo');
    }
    $image = query2array('SELECT id, file FROM '.IMAGES_TABLE.' WHERE id = '.(int)$params['image_id'].';');
    $image = $image[0];
  }

  include_once(PHPWG_ROOT_PATH.'admin/include/functions_permalinks.php');
  $permalink = community_plus_permalink_clean(stripslashes($params['permalink']));
  if ('' === $permalink)
  {
    // the old one keeps working (12.12)
    if (!empty($album['permalink']))
    {
      delete_cat_permalink($cat_id, true);
    }
    $album['permalink'] = null;
  }
  elseif ($permalink !== $album['permalink'])
  {
    if (!community_plus_permalink_valid($permalink))
    {
      return new PwgError(WS_ERR_INVALID_PARAM, 'Invalid permalink');
    }
    if (community_plus_permalink_taken($permalink, $cat_id))
    {
      return new PwgError(409, 'Permalink already taken');
    }
    $page['errors'] = array();
    if (!set_cat_permalink($cat_id, $permalink, true))
    {
      return new PwgError(500, implode(' ', $page['errors']));
    }
    $album['permalink'] = $permalink;
  }
  pwg_activity('album', $cat_id, 'edit');

  $category = array('id' => $cat_id, 'name' => $album['name'], 'permalink' => $album['permalink']);
  return array(
    'permalink' => (string)$album['permalink'],
    'url' => make_index_url(array('category' => $category)),
    'photo_url' => $image ? make_picture_url(array('image_id' => (int)$image['id'], 'image_file' => $image['file'], 'category' => $category)) : null,
    );
}

/**
 * Whether an album is the home album of a member (KONZEPT.md 12.12: it
 * cannot be moved or deleted).
 *
 * @param int $cat_id
 * @return bool
 */
function community_plus_is_home_album($cat_id)
{
  $query = 'SELECT 1 FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' WHERE home_cat_id = '.(int)$cat_id.' LIMIT 1;';
  return count(query2array($query)) > 0;
}

/**
 * Square thumbnails of photos.
 *
 * @param int[] $ids
 * @return string[] id => url
 */
function community_plus_square_urls($ids)
{
  $ids = array_filter(array_map('intval', $ids));
  if (empty($ids))
  {
    return array();
  }
  $urls = array();
  $query = 'SELECT id, path, representative_ext, width, height, rotation FROM '.IMAGES_TABLE.' WHERE id IN ('.implode(',', $ids).');';
  foreach (query2array($query) as $row)
  {
    $urls[(int)$row['id']] = DerivativeImage::url(IMG_SQUARE, $row);
  }
  return $urls;
}

/**
 * Fields of the side panel.
 *
 * @param int $cat_id
 * @return array
 */
function community_plus_ws_album_fields($cat_id)
{
  $row = query2array('SELECT name, comment, image_order, representative_picture_id, permalink FROM '.CATEGORIES_TABLE.' WHERE id = '.(int)$cat_id.';');
  $row = $row[0];
  $cover = null;
  if (!empty($row['representative_picture_id']))
  {
    $urls = community_plus_square_urls(array($row['representative_picture_id']));
    if (isset($urls[$row['representative_picture_id']]))
    {
      $cover = array('id' => (int)$row['representative_picture_id'], 'src' => $urls[$row['representative_picture_id']]);
    }
  }
  return array(
    'name' => (string)$row['name'],
    'comment' => (string)$row['comment'],
    'order' => community_plus_album_order_key($row['image_order']),
    'permalink' => (string)$row['permalink'],
    'cover' => $cover,
    );
}

/**
 * API method
 */
function community_plus_ws_album_get($params, &$service)
{
  if ($error = community_plus_ws_guard(array()))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $album = community_plus_ws_album_context($cat_id, 'edit_album');
  if ($album instanceof PwgError)
  {
    return $album;
  }
  $role = community_plus_current_role($cat_id);
  // the home album stays where it is (12.12)
  $whole = (community_plus_can('move_album', $role) and community_plus_album_movable($cat_id));

  return array_merge(community_plus_ws_album_fields($cat_id), array(
    'cat_id' => $cat_id,
    'parent' => empty($album['id_uppercat']) ? 0 : (int)$album['id_uppercat'],
    // a home album has the name of its member; admins may change it (12.12)
    'can_rename' => (is_admin() or !community_plus_is_home_album($cat_id)),
    'can_move' => $whole,
    'can_delete' => $whole,
    'admin_url' => is_admin() ? get_root_url().'admin.php?page=album-'.$cat_id : null,
    ));
}

/**
 * API method
 */
function community_plus_ws_album_update($params, &$service)
{
  global $conf;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $album = community_plus_ws_album_context($cat_id, 'edit_album');
  if ($album instanceof PwgError)
  {
    return $album;
  }

  $update = array();
  if (null !== $params['name'])
  {
    if (!is_admin() and community_plus_is_home_album($cat_id))
    {
      return new PwgError(403, 'Only an admin renames a home album');
    }
    $name = community_plus_clean_album_name(stripslashes($params['name']));
    // an album keeps a name; the field shows the old one again
    if ('' !== $name)
    {
      $update['name'] = pwg_db_real_escape_string($name);
    }
  }
  if (null !== $params['comment'])
  {
    $comment = community_plus_clean_caption(stripslashes($params['comment']), is_admin() and !empty($conf['allow_html_descriptions']));
    $update['comment'] = null === $comment ? null : pwg_db_real_escape_string($comment);
  }
  if (null !== $params['order'])
  {
    $orders = community_plus_album_orders();
    if (!isset($orders[$params['order']]))
    {
      return new PwgError(WS_ERR_INVALID_PARAM, 'Invalid order');
    }
    if ('manual' == $params['order'])
    {
      community_plus_fill_ranks($cat_id);
    }
    $update['image_order'] = $orders[$params['order']];
    // a sort chosen in the toolbar of the theme would hide the new order
    pwg_unset_session_var('image_order');
  }
  if (!empty($update))
  {
    single_update(CATEGORIES_TABLE, $update, array('id' => $cat_id));
    pwg_activity('album', $cat_id, 'edit');
  }
  return community_plus_ws_album_fields($cat_id);
}

/**
 * Before the order becomes manual: photos without a place get one at the
 * end, in the order the album showed until now (KONZEPT.md 12.12).
 *
 * @param int $cat_id
 */
function community_plus_fill_ranks($cat_id)
{
  global $conf;

  $row = query2array('SELECT image_order FROM '.CATEGORIES_TABLE.' WHERE id = '.(int)$cat_id.';');
  $order = trim((string)$row[0]['image_order']);
  if ('' === $order or 'manual' == community_plus_album_order_key($order))
  {
    $order = trim(preg_replace('/^\s*ORDER\s+BY\s+/i', '', $conf['order_by']));
  }
  $query = '
SELECT ic.image_id
  FROM '.IMAGE_CATEGORY_TABLE.' AS ic INNER JOIN '.IMAGES_TABLE.' AS i ON i.id = ic.image_id
  WHERE ic.category_id = '.(int)$cat_id.' AND ic.rank IS NULL
  ORDER BY '.$order.'
;';
  $ids = query2array($query, null, 'image_id');
  if (empty($ids))
  {
    return;
  }
  $max = query2array('SELECT MAX(`rank`) AS m FROM '.IMAGE_CATEGORY_TABLE.' WHERE category_id = '.(int)$cat_id.';');
  $rank = (int)$max[0]['m'];
  $rows = array();
  foreach ($ids as $id)
  {
    $rows[] = array('category_id' => (int)$cat_id, 'image_id' => (int)$id, 'rank' => ++$rank);
  }
  mass_updates(IMAGE_CATEGORY_TABLE, array('primary' => array('category_id', 'image_id'), 'update' => array('rank')), $rows);
}

/**
 * The album and its sub-albums the current user sees, the album first.
 *
 * @param int $cat_id
 * @return array[] 'id', 'name', 'uppercats'
 */
function community_plus_album_and_below($cat_id)
{
  global $user;

  $forbidden = array_filter(array_map('intval', explode(',', $user['forbidden_categories'])));
  $storage = community_plus_storage_album();
  $query = '
SELECT id, name, uppercats, global_rank
  FROM '.CATEGORIES_TABLE.'
  WHERE (id = '.(int)$cat_id.' OR uppercats REGEXP \'(^|,)'.(int)$cat_id.',\')'
    .(empty($forbidden) ? '' : ' AND id NOT IN ('.implode(',', $forbidden).')')
    .($storage ? ' AND id != '.(int)$storage : '').'
;';
  $rows = query2array($query);
  usort($rows, function ($a, $b) use ($cat_id) {
    if ($a['id'] == $cat_id or $b['id'] == $cat_id)
    {
      return $a['id'] == $cat_id ? -1 : 1;
    }
    return strnatcmp($a['global_rank'], $b['global_rank']);
  });
  return $rows;
}

/**
 * API method
 */
function community_plus_ws_album_covers($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard(array()))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $album = community_plus_ws_album_context($cat_id, 'edit_album');
  if ($album instanceof PwgError)
  {
    return $album;
  }

  $albums = community_plus_album_and_below($cat_id);
  $ids = array_map('intval', array_column($albums, 'id'));
  $level = isset($user['level']) ? (int)$user['level'] : 0;
  $query = '
SELECT ic.category_id, i.id, i.path, i.representative_ext, i.width, i.height, i.rotation, i.name, i.file
  FROM '.IMAGE_CATEGORY_TABLE.' AS ic INNER JOIN '.IMAGES_TABLE.' AS i ON i.id = ic.image_id
  WHERE ic.category_id IN ('.implode(',', $ids).') AND i.level <= '.$level.'
  ORDER BY FIELD(ic.category_id, '.implode(',', $ids).'), ic.rank, i.date_creation, i.id
  LIMIT 3000
;';
  $photos = array();
  $seen = array();
  $with = array();
  foreach (query2array($query) as $row)
  {
    $id = (int)$row['id'];
    if (isset($seen[$id]))
    {
      continue;
    }
    $seen[$id] = true;
    $with[(int)$row['category_id']] = true;
    $photos[] = array(
      'id' => $id,
      'album' => (int)$row['category_id'],
      'src' => DerivativeImage::url(IMG_SQUARE, $row),
      'name' => empty($row['name']) ? get_name_from_file($row['file']) : community_plus_plain_name($row['name']),
      );
  }
  $list = array();
  foreach ($albums as $a)
  {
    if (isset($with[(int)$a['id']]))
    {
      $list[] = array('id' => (int)$a['id'], 'name' => community_plus_plain_name($a['name']));
    }
  }
  return array('albums' => $list, 'photos' => $photos);
}

/**
 * API method
 */
function community_plus_ws_album_cover_set($params, &$service)
{
  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $album = community_plus_ws_album_context($cat_id, 'edit_album');
  if ($album instanceof PwgError)
  {
    return $album;
  }
  $ids = array_map('intval', array_column(community_plus_album_and_below($cat_id), 'id'));
  $photos = community_plus_visible_photos(array((int)$params['image_id']));
  if (!isset($photos[$params['image_id']]) or !array_intersect($ids, $photos[$params['image_id']]['albums']))
  {
    return new PwgError(404, 'Invalid photo');
  }
  // as pwg.categories.setRepresentative of the core
  single_update(CATEGORIES_TABLE, array('representative_picture_id' => (int)$params['image_id']), array('id' => $cat_id));
  pwg_query('UPDATE '.USER_CACHE_CATEGORIES_TABLE.' SET user_representative_picture_id = NULL WHERE cat_id = '.$cat_id.';');
  pwg_activity('album', $cat_id, 'edit', array('image_id' => (int)$params['image_id']));

  return community_plus_ws_album_fields($cat_id);
}

/**
 * Photos of an album the current user sees, in the order the album shows
 * them now.
 *
 * @param int $cat_id
 * @return array[] 'id', 'path', 'representative_ext', 'width', 'height', 'rotation', 'name', 'file'
 */
function community_plus_album_photo_rows($cat_id)
{
  global $conf, $user;

  $row = query2array('SELECT image_order FROM '.CATEGORIES_TABLE.' WHERE id = '.(int)$cat_id.';');
  $order = trim((string)$row[0]['image_order']);
  if ('' === $order)
  {
    $order = trim(preg_replace('/^\s*ORDER\s+BY\s+/i', '', $conf['order_by']));
  }
  $level = isset($user['level']) ? (int)$user['level'] : 0;
  $query = '
SELECT i.id, i.path, i.representative_ext, i.width, i.height, i.rotation, i.name, i.file, ic.rank
  FROM '.IMAGE_CATEGORY_TABLE.' AS ic INNER JOIN '.IMAGES_TABLE.' AS i ON i.id = ic.image_id
  WHERE ic.category_id = '.(int)$cat_id.' AND i.level <= '.$level.'
  ORDER BY '.$order.', i.id
;';
  return query2array($query);
}

/**
 * API method
 */
function community_plus_ws_album_photos($params, &$service)
{
  if ($error = community_plus_ws_guard(array()))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $album = community_plus_ws_album_context($cat_id, 'edit_album');
  if ($album instanceof PwgError)
  {
    return $album;
  }
  $rows = community_plus_album_photo_rows($cat_id);
  // the caption in this album (5.4)
  $captions = array();
  if (!empty($rows))
  {
    $query = 'SELECT image_id, name FROM '.COMMUNITY_PLUS_ADDED_TABLE.' WHERE cat_id = '.$cat_id.' AND name IS NOT NULL;';
    $captions = query2array($query, 'image_id', 'name');
  }
  $photos = array();
  foreach ($rows as $row)
  {
    $name = isset($captions[$row['id']]) ? $captions[$row['id']] : $row['name'];
    $photos[] = array(
      'id' => (int)$row['id'],
      'src' => DerivativeImage::url(IMG_SQUARE, $row),
      'name' => empty($name) ? get_name_from_file($row['file']) : community_plus_plain_name($name),
      );
  }
  $order = query2array('SELECT image_order FROM '.CATEGORIES_TABLE.' WHERE id = '.$cat_id.';');
  return array(
    'manual' => ('manual' == community_plus_album_order_key($order[0]['image_order'])),
    'photos' => $photos,
    );
}

/**
 * API method
 */
function community_plus_ws_album_ranks_set($params, &$service)
{
  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $album = community_plus_ws_album_context($cat_id, 'edit_album');
  if ($album instanceof PwgError)
  {
    return $album;
  }
  $wanted = array_values(array_unique(array_map('intval', $params['image_ids'])));
  $all = query2array('SELECT image_id FROM '.IMAGE_CATEGORY_TABLE.' WHERE category_id = '.$cat_id.' ORDER BY `rank`, image_id;', null, 'image_id');
  $all = array_map('intval', $all);
  $order = community_plus_rank_order($wanted, $all);
  $rows = array();
  foreach ($order as $i => $id)
  {
    $rows[] = array('category_id' => $cat_id, 'image_id' => $id, 'rank' => $i + 1);
  }
  if (!empty($rows))
  {
    mass_updates(IMAGE_CATEGORY_TABLE, array('primary' => array('category_id', 'image_id'), 'update' => array('rank')), $rows);
  }
  single_update(CATEGORIES_TABLE, array('image_order' => '`rank` ASC'), array('id' => $cat_id));
  pwg_unset_session_var('image_order');
  pwg_activity('album', $cat_id, 'edit');
  return array('order' => 'manual');
}

/**
 * The album and all albums below it.
 *
 * @param int $cat_id
 * @return array[] 'id', 'status', 'name', 'uppercats', 'dir'
 */
function community_plus_album_subtree($cat_id)
{
  $query = '
SELECT id, status, name, uppercats, dir
  FROM '.CATEGORIES_TABLE.'
  WHERE id = '.(int)$cat_id.' OR uppercats REGEXP \'(^|,)'.(int)$cat_id.',\'
;';
  return query2array($query);
}

/**
 * Whether an album as a whole may be moved and deleted from the gallery
 * (12.12): not a home album, nothing from a directory of the server below
 * it (the core would delete those photos with the album, and moves such
 * albums only by synchronising).
 *
 * @param int $cat_id
 * @return bool
 */
function community_plus_album_movable($cat_id)
{
  if (community_plus_is_home_album($cat_id))
  {
    return false;
  }
  foreach (community_plus_album_subtree($cat_id) as $a)
  {
    if (!empty($a['dir']))
    {
      return false;
    }
  }
  return true;
}

/**
 * The album as a whole: owners only (12.12), see community_plus_album_movable().
 *
 * @param int $cat_id
 * @return array|PwgError album row
 */
function community_plus_ws_album_whole($cat_id)
{
  $album = community_plus_ws_album_context($cat_id, 'move_album');
  if ($album instanceof PwgError)
  {
    return $album;
  }
  if (!community_plus_album_movable($cat_id))
  {
    return new PwgError(403, 'This album stays');
  }
  return $album;
}

/**
 * API method
 */
function community_plus_ws_album_move($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $album = community_plus_ws_album_whole($cat_id);
  if ($album instanceof PwgError)
  {
    return $album;
  }

  $parent_id = (int)$params['parent_id'];
  $parent = null;
  $parent_chain = array();
  if ($parent_id)
  {
    $found = community_plus_albums(array($parent_id));
    $forbidden = array_map('intval', explode(',', $user['forbidden_categories']));
    if (!isset($found[$parent_id]) or $parent_id == community_plus_storage_album() or in_array($parent_id, $forbidden))
    {
      return new PwgError(404, 'Invalid album');
    }
    $parent = $found[$parent_id];
    $parent_chain = array_map('intval', explode(',', $parent['uppercats']));
    if (!community_plus_can('create_subalbum', community_plus_current_role($parent_id)))
    {
      return new PwgError(403, 'Access denied');
    }
  }
  $album_chain = array_map('intval', explode(',', $album['uppercats']));
  if (!community_plus_valid_album_target($cat_id, $album_chain, $parent_id, $parent_chain, is_admin()))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'Invalid target');
  }

  // what changes (12.12): inherited rights, visibility
  $new_chain = array_merge($parent_chain, array($cat_id));
  $acl = community_plus_acl(array_unique(array_merge($album_chain, $new_chain)));
  $changes = community_plus_inherit_changes(
    community_plus_inherited_entries($album_chain, $acl),
    community_plus_inherited_entries($new_chain, $acl));
  $becomes_private = ('public' == $album['status'] and $parent and 'private' == $parent['status']);
  $locked = function ($chain) use ($cat_id) {
    foreach (community_plus_albums(array_diff($chain, array($cat_id))) as $a)
    {
      if (!$a['visible'])
      {
        return true;
      }
    }
    return false;
  };
  $becomes_locked = (!$locked($album_chain) and $locked($new_chain));

  if (!$params['confirm'] and (!empty($changes) or $becomes_private or $becomes_locked))
  {
    $members = community_plus_members();
    $groups = community_plus_groups();
    $names = array(0 => '–', 1 => l10n('Contribute (role)'), 2 => l10n('Edit (role)'), 3 => l10n('Manage (role)'), 4 => l10n('Owner (role)'));
    $rights = array();
    foreach ($changes as $key => $change)
    {
      $who = community_plus_ws_describe($key, $members, $groups);
      $rights[] = array('name' => $who['name'], 'type' => $who['type'], 'from' => $names[$change['from']], 'to' => $names[$change['to']],
        'me' => ($key === community_plus_subject_key('user', $user['id'])));
    }
    return array('done' => false, 'rights' => $rights, 'private' => $becomes_private, 'locked' => $becomes_locked);
  }

  // for "Undo": status and access of the albums before
  $subtree = community_plus_album_subtree($cat_id);
  $ids = array_map('intval', array_column($subtree, 'id'));
  $users = query2array('SELECT user_id, cat_id FROM '.USER_ACCESS_TABLE.' WHERE cat_id IN ('.implode(',', $ids).');');
  $groups_access = query2array('SELECT group_id, cat_id FROM '.GROUP_ACCESS_TABLE.' WHERE cat_id IN ('.implode(',', $ids).');');

  $old_parent = count($album_chain) > 1 ? $album_chain[count($album_chain) - 2] : 0;
  // the order of the albums at the old place, for "Undo"
  $siblings = query2array('SELECT id, `rank` FROM '.CATEGORIES_TABLE.' WHERE id_uppercat '.($old_parent ? '= '.$old_parent : 'IS NULL').';', 'id', 'rank');

  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
  move_categories(array($cat_id), $parent_id ? $parent_id : -1);
  // at the new place it comes last
  $max = query2array('SELECT MAX(`rank`) AS m FROM '.CATEGORIES_TABLE.' WHERE id_uppercat '.($parent_id ? '= '.$parent_id : 'IS NULL').' AND id != '.$cat_id.';');
  single_update(CATEGORIES_TABLE, array('rank' => (int)$max[0]['m'] + 1), array('id' => $cat_id));
  update_global_rank();
  invalidate_user_cache();

  $undo = community_plus_set_undo(array(
    'type' => 'album_move',
    'cat' => $cat_id,
    'parent' => $old_parent,
    'siblings' => $siblings,
    'public' => array_map('intval', array_column(array_filter($subtree, function ($a) { return 'public' == $a['status']; }), 'id')),
    'users' => $users,
    'groups' => $groups_access,
    ));
  return array(
    'done' => true,
    'name' => community_plus_plain_name($album['name']),
    'parent_name' => $parent ? community_plus_plain_name($parent['name']) : l10n('Top level'),
    'undo_id' => $undo,
    );
}

/**
 * Undo of "Move" (called from community_plus_ws_undo).
 *
 * @param array $action
 */
function community_plus_undo_album_move($action)
{
  $cat_id = (int)$action['cat'];
  if (!count(community_plus_albums(array($cat_id))))
  {
    return;
  }
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
  move_categories(array($cat_id), $action['parent'] ? (int)$action['parent'] : -1);
  // the old order of the albums there
  $rows = array();
  foreach ($action['siblings'] as $id => $rank)
  {
    $rows[] = array('id' => (int)$id, 'rank' => (int)$rank);
  }
  if (!empty($rows))
  {
    mass_updates(CATEGORIES_TABLE, array('primary' => array('id'), 'update' => array('rank')), $rows);
  }
  update_global_rank();
  if (!empty($action['public']))
  {
    pwg_query('UPDATE '.CATEGORIES_TABLE.' SET status = \'public\' WHERE id IN ('.implode(',', array_map('intval', $action['public'])).');');
  }
  $rows = array();
  foreach ($action['users'] as $row)
  {
    $rows[] = '('.(int)$row['user_id'].','.(int)$row['cat_id'].')';
  }
  if (!empty($rows))
  {
    pwg_query('INSERT IGNORE INTO '.USER_ACCESS_TABLE.' (user_id, cat_id) VALUES '.implode(',', $rows).';');
  }
  $rows = array();
  foreach ($action['groups'] as $row)
  {
    $rows[] = '('.(int)$row['group_id'].','.(int)$row['cat_id'].')';
  }
  if (!empty($rows))
  {
    pwg_query('INSERT IGNORE INTO '.GROUP_ACCESS_TABLE.' (group_id, cat_id) VALUES '.implode(',', $rows).';');
  }
  invalidate_user_cache();
}

/**
 * API method
 */
function community_plus_ws_album_delete($params, &$service)
{
  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $album = community_plus_ws_album_whole($cat_id);
  if ($album instanceof PwgError)
  {
    return $album;
  }

  $subtree = community_plus_album_subtree($cat_id);
  $ids = array_map('intval', array_column($subtree, 'id'));
  $list = implode(',', $ids);
  // home albums of members below it stay: the album cannot go (12.12)
  $homes = query2array('SELECT home_cat_id FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.' WHERE home_cat_id IN ('.$list.');');
  $photos = array_map('intval', query2array('SELECT DISTINCT image_id FROM '.IMAGE_CATEGORY_TABLE.' WHERE category_id IN ('.$list.');', null, 'image_id'));
  $elsewhere = empty($photos) ? array() : array_map('intval', query2array('
SELECT DISTINCT image_id
  FROM '.IMAGE_CATEGORY_TABLE.'
  WHERE image_id IN ('.implode(',', $photos).') AND category_id NOT IN ('.$list.')
;', null, 'image_id'));

  $parent_id = empty($album['id_uppercat']) ? 0 : (int)$album['id_uppercat'];
  if (!$params['confirm'] or !empty($homes))
  {
    return array(
      'done' => false,
      'name' => community_plus_plain_name($album['name']),
      'sub_albums' => count($ids) - 1,
      'photos' => count($photos),
      'elsewhere' => count($elsewhere),
      'loose' => count($photos) - count($elsewhere),
      'homes' => count($homes),
      );
  }

  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
  // no trash and no undo (7.6); photos only here stay in "My photos"
  delete_categories(array($cat_id), 'no_delete');
  community_plus_after_links($parent_id ? array($parent_id) : array(), $photos);
  pwg_activity('album', $cat_id, 'delete');

  if ($parent_id)
  {
    $parent = community_plus_albums(array($parent_id));
    $url = make_index_url(array('category' => array('id' => $parent_id, 'name' => $parent[$parent_id]['name'], 'permalink' => $parent[$parent_id]['permalink'])));
  }
  else
  {
    $url = make_index_url();
  }
  return array('done' => true, 'name' => community_plus_plain_name($album['name']), 'url' => $url);
}

/**
 * API method
 */
function community_plus_ws_album_info($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard(array()))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  $albums = community_plus_albums(array($cat_id));
  $forbidden = array_map('intval', explode(',', $user['forbidden_categories']));
  if (!isset($albums[$cat_id]) or $cat_id == community_plus_storage_album() or in_array($cat_id, $forbidden))
  {
    return new PwgError(404, 'Invalid album');
  }
  $album = $albums[$cat_id];
  $chain = array_map('intval', explode(',', $album['uppercats']));
  $acl = community_plus_acl($chain);
  $own = isset($acl[$cat_id]) ? $acl[$cat_id] : array();
  $inherited = community_plus_inherited_entries($chain, $acl);
  $names = community_plus_albums($chain);
  $members = community_plus_members();
  $groups = community_plus_groups();

  // per subject the role that counts here, and where it comes from
  $entries = array();
  foreach (array_unique(array_merge(array_keys($own), array_keys($inherited))) as $key)
  {
    $mine = isset($own[$key]) ? (int)$own[$key] : 0;
    $from = isset($inherited[$key]) ? $inherited[$key] : null;
    $who = community_plus_ws_describe($key, $members, $groups);
    $entry = array(
      'subject' => $key,
      'name' => $who['name'],
      'type' => $who['type'],
      'count' => $who['count'],
      'me' => ($key === community_plus_subject_key('user', $user['id'])),
      'role' => ($from and $from['role'] > $mine) ? $from['role'] : $mine,
      'from' => ($from and $from['role'] >= $mine) ? community_plus_plain_name($names[$from['source']]['name']) : null,
      );
    $entries[] = $entry;
  }
  // owners first; within a role "all members", groups, members by name
  usort($entries, function ($a, $b) {
    if ($a['role'] != $b['role'])
    {
      return $b['role'] - $a['role'];
    }
    $rank = array('all' => 0, 'group' => 1, 'user' => 2);
    if ($rank[$a['type']] != $rank[$b['type']])
    {
      return $rank[$a['type']] - $rank[$b['type']];
    }
    return strnatcasecmp($a['name'], $b['name']);
  });

  $entries = community_plus_ws_group_people($entries);
  $owners = array_filter($entries, function ($e) { return COMMUNITY_PLUS_ROLE_OWNER == $e['role']; });
  return array(
    'name' => community_plus_plain_name($album['name']),
    'mine' => (int)community_plus_current_role($cat_id),
    'entries' => $entries,
    'no_owner' => empty($owners),
    );
}
