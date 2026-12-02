<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Actions on photos (milestone 4a, KONZEPT.md 7): add, move, remove from an
 * album, delete into the trash, restore, delete for good, hand over. The
 * callers check the tasks per photo; links are made and broken only through
 * the core (associate_images_to_categories, dissociate_images_from_category,
 * delete_elements). Photos in no album hang at the storage album (7.8).
 */

include_once(COMMUNITY_PLUS_PATH . 'include/albums.inc.php');
include_once(COMMUNITY_PLUS_PATH . 'include/upload.inc.php');

/**
 * Photos with the fields the rules need.
 *
 * @param int[] $ids
 * @return array id => ('id', 'added_by', 'level', 'name', 'comment', 'storage_category_id')
 */
function community_plus_photos($ids)
{
  $ids = array_values(array_filter(array_map('intval', (array)$ids)));
  if (empty($ids))
  {
    return array();
  }
  $query = '
SELECT id, added_by, level, name, comment, storage_category_id
  FROM '.IMAGES_TABLE.'
  WHERE id IN ('.implode(',', $ids).')
;';
  return query2array($query, 'id');
}

/**
 * Albums of the given photos, without the storage album (7.8).
 *
 * @param int[] $ids
 * @return array image_id => int[] album ids; photos in no album are missing
 */
function community_plus_photo_albums($ids)
{
  $ids = array_values(array_filter(array_map('intval', (array)$ids)));
  $out = array();
  if (empty($ids))
  {
    return $out;
  }
  $storage = community_plus_storage_album();
  $query = '
SELECT image_id, category_id
  FROM '.IMAGE_CATEGORY_TABLE.'
  WHERE image_id IN ('.implode(',', $ids).')
    AND category_id <> '.(int)$storage.'
;';
  foreach (query2array($query) as $row)
  {
    $out[(int)$row['image_id']][] = (int)$row['category_id'];
  }
  return $out;
}

/**
 * Photos that are in a trash, of anybody or of one user.
 *
 * @param int[] $ids
 * @param int $user_id 0 for any trash
 * @return int[]
 */
function community_plus_in_trash($ids, $user_id=0)
{
  $ids = array_values(array_filter(array_map('intval', (array)$ids)));
  if (empty($ids))
  {
    return array();
  }
  $query = '
SELECT DISTINCT image_id
  FROM '.COMMUNITY_PLUS_TRASH_TABLE.'
  WHERE image_id IN ('.implode(',', $ids).')
  '.($user_id ? 'AND user_id = '.(int)$user_id : '').'
;';
  return array_map('intval', query2array($query, null, 'image_id'));
}

/**
 * Own caption of photos added to an album (KONZEPT.md 5.4).
 *
 * @param int[] $ids
 * @param int $cat_id
 * @return array image_id => ('name', 'comment')
 */
function community_plus_added_captions($ids, $cat_id)
{
  $ids = array_values(array_filter(array_map('intval', (array)$ids)));
  if (empty($ids))
  {
    return array();
  }
  $query = '
SELECT image_id, name, comment
  FROM '.COMMUNITY_PLUS_ADDED_TABLE.'
  WHERE cat_id = '.(int)$cat_id.'
    AND image_id IN ('.implode(',', $ids).')
;';
  return query2array($query, 'image_id');
}

/**
 * Escaped value for single_insert() / single_update(), which do not escape.
 *
 * @param string|null $value
 * @return string|null
 */
function community_plus_sql_text($value)
{
  return null === $value ? null : pwg_db_real_escape_string($value);
}

/**
 * Photos in no album hang at the storage album, the others not (7.8).
 *
 * @param int[] $ids
 * @return int the storage album if a link changed, else 0
 */
function community_plus_sync_storage($ids)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
  if (empty($ids))
  {
    return 0;
  }
  $albums = community_plus_photo_albums($ids);
  $loose = array();
  foreach ($ids as $id)
  {
    if (community_plus_needs_storage(isset($albums[$id]) ? $albums[$id] : array()))
    {
      $loose[] = $id;
    }
  }

  $storage = community_plus_storage_album(!empty($loose));
  if (!$storage)
  {
    return 0;
  }
  $linked = array_map('intval', query2array('
SELECT image_id
  FROM '.IMAGE_CATEGORY_TABLE.'
  WHERE category_id = '.$storage.'
    AND image_id IN ('.implode(',', $ids).')
;', null, 'image_id'));

  $link = array_values(array_diff($loose, $linked));
  $unlink = array_values(array_diff($linked, $loose));
  if (!empty($link))
  {
    community_plus_seal_storage($storage);
    associate_images_to_categories($link, array($storage));
  }
  if (!empty($unlink))
  {
    dissociate_images_from_category($unlink, $storage);
  }
  return (empty($link) and empty($unlink)) ? 0 : $storage;
}

/**
 * Core house-keeping after links changed, with the storage album.
 *
 * @param int[] $cat_ids
 * @param int[] $image_ids
 */
function community_plus_after_links($cat_ids, $image_ids)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
  include_once(PHPWG_ROOT_PATH.'include/functions_rate.inc.php');

  $storage = community_plus_sync_storage($image_ids);
  if ($storage)
  {
    $cat_ids[] = $storage;
  }
  $cat_ids = array_values(array_unique(array_filter(array_map('intval', $cat_ids))));
  if (!empty($cat_ids))
  {
    update_category($cat_ids);
  }
  if (!empty($image_ids))
  {
    // Like & Bravo: the mode of a photo follows its albums (KONZEPT.md 10)
    update_rating_score(array_values(array_map('intval', $image_ids)));
  }
  invalidate_user_cache();
}

// +-----------------------------------------------------------------------+
// | Links (rights are checked by the callers)                             |
// +-----------------------------------------------------------------------+

/**
 * Adds photos to an album as "added", with the caption they show in the
 * source album (KONZEPT.md 5.4).
 *
 * @param int[] $ids allowed photos
 * @param int $target
 * @param int $source album the photos come from, 0 without one (lists)
 * @return int[] photos added (not those already there)
 */
function community_plus_op_add($ids, $target, $source)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  $albums = community_plus_photo_albums($ids);
  $photos = community_plus_photos($ids);
  $source_captions = $source ? community_plus_added_captions($ids, $source) : array();

  $new = array();
  foreach ($ids as $id)
  {
    if (!isset($photos[$id]) or (isset($albums[$id]) and in_array($target, $albums[$id])))
    {
      continue;
    }
    $new[] = $id;
  }
  if (empty($new))
  {
    return array();
  }

  associate_images_to_categories($new, array($target));
  foreach ($new as $id)
  {
    $caption = isset($source_captions[$id]) ? $source_captions[$id] : $photos[$id];
    single_insert(COMMUNITY_PLUS_ADDED_TABLE, array(
      'image_id' => $id,
      'cat_id' => $target,
      'name' => community_plus_sql_text($caption['name']),
      'comment' => community_plus_sql_text($caption['comment']),
      ), array('ignore' => true));
  }
  community_plus_after_links(array($target), $new);
  return $new;
}

/**
 * Takes photos out of an album, without the trash (undo of "add").
 *
 * @param int[] $ids
 * @param int $cat_id
 */
function community_plus_op_unlink($ids, $cat_id)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
  $ids = array_values(array_map('intval', $ids));
  if (empty($ids))
  {
    return;
  }
  dissociate_images_from_category($ids, (int)$cat_id);
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_ADDED_TABLE.' WHERE cat_id = '.(int)$cat_id.' AND image_id IN ('.implode(',', $ids).');');
  community_plus_after_links(array($cat_id), $ids);
}

/**
 * Moves photos: the way they lie goes with them, with the caption
 * (KONZEPT.md 5.4). A photo already in the target only leaves the source.
 *
 * @param int[] $ids allowed photos
 * @param int $from
 * @param int $to
 * @return array 'moved' (int[]), 'was_there' (int[])
 */
function community_plus_op_move($ids, $from, $to)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  $albums = community_plus_photo_albums($ids);
  $captions = community_plus_added_captions($ids, $from);
  $moved = array();
  $was_there = array();
  foreach ($ids as $id)
  {
    if (!isset($albums[$id]) or !in_array($from, $albums[$id]))
    {
      continue;
    }
    if (in_array($to, $albums[$id]))
    {
      $was_there[] = $id;
    }
    else
    {
      $moved[] = $id;
    }
  }
  if (!empty($moved))
  {
    associate_images_to_categories($moved, array($to));
    foreach ($moved as $id)
    {
      if (isset($captions[$id]))
      {
        single_insert(COMMUNITY_PLUS_ADDED_TABLE, array(
          'image_id' => $id,
          'cat_id' => $to,
          'name' => community_plus_sql_text($captions[$id]['name']),
          'comment' => community_plus_sql_text($captions[$id]['comment']),
          ), array('ignore' => true));
      }
    }
  }
  $all = array_merge($moved, $was_there);
  if (!empty($all))
  {
    dissociate_images_from_category($all, $from);
    pwg_query('DELETE FROM '.COMMUNITY_PLUS_ADDED_TABLE.' WHERE cat_id = '.(int)$from.' AND image_id IN ('.implode(',', $all).');');
    community_plus_after_links(array($from, $to), $all);
  }
  return array('moved' => $moved, 'was_there' => $was_there);
}

/**
 * Place, way of lying and caption of photos in an album, to put them back.
 *
 * @param int[] $ids
 * @param int $cat_id
 * @return array image_id => ('rank', 'added' (bool), 'name', 'comment')
 */
function community_plus_link_snapshot($ids, $cat_id)
{
  $ids = array_values(array_filter(array_map('intval', $ids)));
  if (empty($ids))
  {
    return array();
  }
  $query = '
SELECT image_id, `rank`
  FROM '.IMAGE_CATEGORY_TABLE.'
  WHERE category_id = '.(int)$cat_id.'
    AND image_id IN ('.implode(',', $ids).')
;';
  $captions = community_plus_added_captions($ids, $cat_id);
  $snapshot = array();
  foreach (query2array($query) as $row)
  {
    $id = (int)$row['image_id'];
    $snapshot[$id] = array(
      'rank' => null === $row['rank'] ? null : (int)$row['rank'],
      'added' => isset($captions[$id]),
      'name' => isset($captions[$id]) ? $captions[$id]['name'] : null,
      'comment' => isset($captions[$id]) ? $captions[$id]['comment'] : null,
      );
  }
  return $snapshot;
}

/**
 * Puts one photo back into an album: at its old place, in the same way of
 * lying, with the same caption. Does not run the house-keeping.
 *
 * @param int $id
 * @param int $cat_id
 * @param array $link 'rank', 'added' (bool), 'name', 'comment'
 * @param int[] $current albums the photo lies in now
 */
function community_plus_put_back($id, $cat_id, $link, $current)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  if (!in_array((int)$cat_id, $current))
  {
    associate_images_to_categories(array((int)$id), array((int)$cat_id));
  }
  if (null !== $link['rank'])
  {
    single_update(IMAGE_CATEGORY_TABLE, array('rank' => (int)$link['rank']), array('image_id' => (int)$id, 'category_id' => (int)$cat_id));
  }
  if ($link['added'])
  {
    single_insert(COMMUNITY_PLUS_ADDED_TABLE, array(
      'image_id' => (int)$id,
      'cat_id' => (int)$cat_id,
      'name' => community_plus_sql_text($link['name']),
      'comment' => community_plus_sql_text($link['comment']),
      ), array('ignore' => true));
  }
}

/**
 * Puts photos back into an album as in a snapshot (undo).
 *
 * @param array $snapshot see community_plus_link_snapshot()
 * @param int $cat_id
 */
function community_plus_link_restore($snapshot, $cat_id)
{
  $current = community_plus_photo_albums(array_keys($snapshot));
  foreach ($snapshot as $id => $link)
  {
    community_plus_put_back((int)$id, (int)$cat_id, $link, isset($current[(int)$id]) ? $current[(int)$id] : array());
  }
}

/**
 * Removes photos from one album, without the trash (KONZEPT.md 7.3).
 *
 * @param int[] $ids allowed photos
 * @param int $cat_id
 * @return array 'removed' (int[]), 'loose' (int[]: in no album afterwards)
 */
function community_plus_op_remove($ids, $cat_id)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  $ids = array_values(array_map('intval', $ids));
  $albums = community_plus_photo_albums($ids);
  $photos = community_plus_photos($ids);
  $done = array();
  foreach ($ids as $id)
  {
    // physical links of synchronised photos cannot be broken
    if (!isset($albums[$id]) or !in_array((int)$cat_id, $albums[$id]) or (int)$photos[$id]['storage_category_id'] == (int)$cat_id)
    {
      continue;
    }
    $done[] = $id;
  }
  if (empty($done))
  {
    return array('removed' => array(), 'loose' => array());
  }
  dissociate_images_from_category($done, (int)$cat_id);
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_ADDED_TABLE.' WHERE cat_id = '.(int)$cat_id.' AND image_id IN ('.implode(',', $done).');');
  community_plus_after_links(array($cat_id), $done);

  $after = community_plus_photo_albums($done);
  return array('removed' => $done, 'loose' => array_values(array_diff($done, array_keys($after))));
}

// +-----------------------------------------------------------------------+
// | Trash (KONZEPT.md 7.4, 7.5)                                           |
// +-----------------------------------------------------------------------+

/**
 * Trash entries of a user with the albums they were taken out of.
 *
 * @param int $user_id
 * @param int[] $ids empty for all
 * @return array image_id => ('deleted_on', 'deleted_ts', 'albums' => cat_id => row)
 */
function community_plus_trash_entries($user_id, $ids=array())
{
  $ids = array_values(array_filter(array_map('intval', (array)$ids)));
  $where = 'user_id = '.(int)$user_id.(empty($ids) ? '' : ' AND image_id IN ('.implode(',', $ids).')');
  $entries = array();
  $query = '
SELECT image_id, deleted_on, UNIX_TIMESTAMP(deleted_on) AS deleted_ts
  FROM '.COMMUNITY_PLUS_TRASH_TABLE.'
  WHERE '.$where.'
  ORDER BY deleted_on DESC, image_id DESC
;';
  foreach (query2array($query) as $row)
  {
    $entries[(int)$row['image_id']] = array('deleted_on' => $row['deleted_on'], 'deleted_ts' => (int)$row['deleted_ts'], 'albums' => array());
  }
  if (empty($entries))
  {
    return $entries;
  }
  $query = '
SELECT image_id, cat_id, cat_name, `rank`, added, name, comment
  FROM '.COMMUNITY_PLUS_TRASH_ALBUM_TABLE.'
  WHERE '.$where.'
;';
  foreach (query2array($query) as $row)
  {
    if (isset($entries[(int)$row['image_id']]))
    {
      $entries[(int)$row['image_id']]['albums'][(int)$row['cat_id']] = array(
        'cat_name' => $row['cat_name'],
        'rank' => null === $row['rank'] ? null : (int)$row['rank'],
        'added' => 'true' == $row['added'],
        'name' => $row['name'],
        'comment' => $row['comment'],
        );
    }
  }
  return $entries;
}

/**
 * Which photos deleting would reach (KONZEPT.md 7.4): an own photo (admins:
 * any) in at least one album the user sees and has at least "contribute" in
 * (admins: any album), or in no album. A photo only in albums without such a
 * role is left out: there is nothing to delete for the user.
 *
 * @param int[] $ids photos the user may delete (own contributions; admins any)
 * @param bool $is_admin
 * @return array image_id => ('scope' => albums taken out of, 'stay' => albums it stays in)
 */
function community_plus_delete_reach($ids, $is_admin)
{
  global $user;

  $ids = array_values(array_unique(array_map('intval', $ids)));
  if (empty($ids))
  {
    return array();
  }
  $albums = community_plus_photo_albums($ids);
  $photos = community_plus_photos($ids);
  $all_cats = array();
  foreach ($albums as $list)
  {
    $all_cats = array_merge($all_cats, $list);
  }
  $all_cats = array_values(array_unique($all_cats));

  // roles only at albums the user sees
  $roles = array();
  if (!$is_admin and !empty($all_cats))
  {
    $forbidden = array_flip(array_map('intval', explode(',', $user['forbidden_categories'])));
    foreach (community_plus_current_roles($all_cats) as $cat_id => $role)
    {
      if (!isset($forbidden[$cat_id]))
      {
        $roles[$cat_id] = $role;
      }
    }
  }
  $storage = community_plus_storage_album();

  $reach = array();
  foreach ($ids as $id)
  {
    if (!isset($photos[$id]))
    {
      continue;
    }
    $in = isset($albums[$id]) ? $albums[$id] : array();
    $one = community_plus_delete_scope($in, $roles, $is_admin, $storage, (int)$photos[$id]['storage_category_id']);
    if (empty($one['scope']) and !empty($in))
    {
      continue;
    }
    $reach[$id] = $one;
  }
  return $reach;
}

/**
 * Deletes photos (KONZEPT.md 7.4): out of all albums the user sees and has
 * at least "contribute" in (admins: all albums), into his trash, with place,
 * way of lying and caption per album. Copies in other albums stay.
 *
 * @param int[] $ids allowed photos (own contributions; admins any)
 * @param int $user_id
 * @param bool $is_admin
 * @return array 'deleted' (int[]), 'copies' (int: links that stay),
 *   'taken' (image_id => int[] albums taken out of), 'previous' (entries before, for undo)
 */
function community_plus_op_delete($ids, $user_id, $is_admin)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  $ids = array_values(array_unique(array_map('intval', $ids)));
  $all = community_plus_delete_reach($ids, $is_admin);
  $cats = array();
  foreach ($all as $one)
  {
    $cats = array_merge($cats, $one['scope']);
  }
  $infos = community_plus_albums(array_values(array_unique($cats)));
  $previous = community_plus_trash_entries($user_id, $ids);
  list($now) = pwg_db_fetch_row(pwg_query('SELECT NOW();'));

  $deleted = array();
  $taken = array();
  $copies = 0;
  $by_cat = array();
  foreach ($all as $id => $reach)
  {
    $snapshot = array();
    foreach ($reach['scope'] as $cat_id)
    {
      $snapshot[$cat_id] = community_plus_link_snapshot(array($id), $cat_id);
      $by_cat[$cat_id][] = $id;
    }

    pwg_query('
INSERT INTO '.COMMUNITY_PLUS_TRASH_TABLE.' (image_id, user_id, deleted_on)
  VALUES ('.$id.', '.(int)$user_id.', \''.$now.'\')
  ON DUPLICATE KEY UPDATE deleted_on = \''.$now.'\'
;');
    foreach ($reach['scope'] as $cat_id)
    {
      $link = isset($snapshot[$cat_id][$id]) ? $snapshot[$cat_id][$id] : array('rank' => null, 'added' => false, 'name' => null, 'comment' => null);
      pwg_query('
REPLACE INTO '.COMMUNITY_PLUS_TRASH_ALBUM_TABLE.' (image_id, user_id, cat_id, cat_name, `rank`, added, name, comment)
  VALUES ('.$id.', '.(int)$user_id.', '.(int)$cat_id.', \''.pwg_db_real_escape_string(isset($infos[$cat_id]) ? $infos[$cat_id]['name'] : '').'\', '
    .(null === $link['rank'] ? 'NULL' : (int)$link['rank']).', \''.($link['added'] ? 'true' : 'false').'\', '
    .(null === $link['name'] ? 'NULL' : '\''.pwg_db_real_escape_string($link['name']).'\'').', '
    .(null === $link['comment'] ? 'NULL' : '\''.pwg_db_real_escape_string($link['comment']).'\'').')
;');
    }
    $deleted[] = $id;
    $taken[$id] = $reach['scope'];
    $copies += count($reach['stay']);
  }

  foreach ($by_cat as $cat_id => $list)
  {
    dissociate_images_from_category($list, (int)$cat_id);
    pwg_query('DELETE FROM '.COMMUNITY_PLUS_ADDED_TABLE.' WHERE cat_id = '.(int)$cat_id.' AND image_id IN ('.implode(',', $list).');');
  }
  if (!empty($deleted))
  {
    community_plus_after_links(array_keys($by_cat), $deleted);
  }
  return array('deleted' => $deleted, 'copies' => $copies, 'taken' => $taken, 'previous' => $previous);
}

/**
 * Restores photos from the trash of a user (KONZEPT.md 7.5): into every
 * remembered album that still exists and in which he still has a role. The
 * photo is in "Meine Fotos" of its contributor in any case.
 *
 * @param int[] $ids
 * @param int $user_id the current user
 * @return array 'restored' (int[]), 'albums' (cat_id => count), 'gone' (names),
 *   'norole' (names), 'own' (bool: all restored photos are own contributions),
 *   'back' (image_id => int[] albums put back into), 'entries' (before, for undo)
 */
function community_plus_op_restore($ids, $user_id)
{
  $entries = community_plus_trash_entries($user_id, $ids);
  $out = array('restored' => array(), 'albums' => array(), 'gone' => array(), 'norole' => array(), 'own' => true, 'back' => array(), 'entries' => $entries);
  if (empty($entries))
  {
    return $out;
  }

  $cats = array();
  foreach ($entries as $entry)
  {
    $cats = array_merge($cats, array_keys($entry['albums']));
  }
  $existing = array_keys(community_plus_albums($cats));
  $roles = community_plus_current_roles($existing);
  $current = community_plus_photo_albums(array_keys($entries));
  $photos = community_plus_photos(array_keys($entries));
  $touched = array();

  foreach ($entries as $id => $entry)
  {
    $targets = community_plus_restore_targets(array_keys($entry['albums']), $existing, $roles);
    $out['back'][$id] = $targets['back'];
    foreach ($targets['back'] as $cat_id)
    {
      community_plus_put_back($id, $cat_id, $entry['albums'][$cat_id], isset($current[$id]) ? $current[$id] : array());
      $out['albums'][$cat_id] = (isset($out['albums'][$cat_id]) ? $out['albums'][$cat_id] : 0) + 1;
      $touched[] = $cat_id;
    }
    foreach ($targets['gone'] as $cat_id)
    {
      $out['gone'][$entry['albums'][$cat_id]['cat_name']] = true;
    }
    foreach ($targets['norole'] as $cat_id)
    {
      $out['norole'][$entry['albums'][$cat_id]['cat_name']] = true;
    }
    if (isset($photos[$id]) and (int)$photos[$id]['added_by'] != (int)$user_id)
    {
      $out['own'] = false;
    }
    $out['restored'][] = (int)$id;
  }

  $list = implode(',', $out['restored']);
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_TABLE.' WHERE user_id = '.(int)$user_id.' AND image_id IN ('.$list.');');
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_ALBUM_TABLE.' WHERE user_id = '.(int)$user_id.' AND image_id IN ('.$list.');');
  community_plus_after_links($touched, $out['restored']);

  $out['gone'] = array_keys($out['gone']);
  $out['norole'] = array_keys($out['norole']);
  return $out;
}

/**
 * Undo of "Delete": puts the photos back into the albums this deletion took
 * them out of and brings back the entries that were there before.
 *
 * @param array $taken image_id => int[] albums
 * @param array $previous entries before the deletion, see community_plus_trash_entries()
 * @param int $user_id
 */
function community_plus_undo_delete($taken, $previous, $user_id)
{
  $ids = array_map('intval', array_keys($taken));
  $entries = community_plus_trash_entries($user_id, $ids);
  $current = community_plus_photo_albums($ids);
  $touched = array();
  foreach ($taken as $id => $cats)
  {
    $id = (int)$id;
    foreach ($cats as $cat_id)
    {
      if (isset($entries[$id]['albums'][(int)$cat_id]))
      {
        community_plus_put_back($id, (int)$cat_id, $entries[$id]['albums'][(int)$cat_id], isset($current[$id]) ? $current[$id] : array());
        $touched[] = (int)$cat_id;
      }
    }
    pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_TABLE.' WHERE user_id = '.(int)$user_id.' AND image_id = '.$id.';');
    pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_ALBUM_TABLE.' WHERE user_id = '.(int)$user_id.' AND image_id = '.$id.';');
    if (isset($previous[$id]))
    {
      community_plus_insert_entry($id, $user_id, $previous[$id]);
    }
  }
  community_plus_after_links($touched, $ids);
}

/**
 * Undo of "Restore": takes the photos out of the albums they were put back
 * into and brings back their trash entries as they were.
 *
 * @param array $back image_id => int[] albums
 * @param array $entries see community_plus_trash_entries()
 * @param int $user_id
 */
function community_plus_undo_restore($back, $entries, $user_id)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  $touched = array();
  foreach ($back as $id => $cats)
  {
    $id = (int)$id;
    if (!isset($entries[$id]))
    {
      continue;
    }
    foreach ($cats as $cat_id)
    {
      dissociate_images_from_category(array($id), (int)$cat_id);
      pwg_query('DELETE FROM '.COMMUNITY_PLUS_ADDED_TABLE.' WHERE cat_id = '.(int)$cat_id.' AND image_id = '.$id.';');
      $touched[] = (int)$cat_id;
    }
    pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_TABLE.' WHERE user_id = '.(int)$user_id.' AND image_id = '.$id.';');
    pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_ALBUM_TABLE.' WHERE user_id = '.(int)$user_id.' AND image_id = '.$id.';');
    community_plus_insert_entry($id, $user_id, $entries[$id]);
  }
  community_plus_after_links($touched, array_map('intval', array_keys($back)));
}

/**
 * Writes a trash entry as read by community_plus_trash_entries().
 *
 * @param int $id
 * @param int $user_id
 * @param array $entry
 */
function community_plus_insert_entry($id, $user_id, $entry)
{
  single_insert(COMMUNITY_PLUS_TRASH_TABLE, array('image_id' => (int)$id, 'user_id' => (int)$user_id, 'deleted_on' => $entry['deleted_on']));
  foreach ($entry['albums'] as $cat_id => $row)
  {
    single_insert(COMMUNITY_PLUS_TRASH_ALBUM_TABLE, array(
      'image_id' => (int)$id,
      'user_id' => (int)$user_id,
      'cat_id' => (int)$cat_id,
      'cat_name' => community_plus_sql_text($row['cat_name']),
      'rank' => $row['rank'],
      'added' => $row['added'] ? 'true' : 'false',
      'name' => community_plus_sql_text($row['name']),
      'comment' => community_plus_sql_text($row['comment']),
      ));
  }
}

/**
 * What "Delete for good" does to photos of the trash of a user: those in no
 * album and in no other trash afterwards leave the gallery (KONZEPT.md 7.5).
 *
 * @param int[] $ids entries of the user
 * @param int $user_id
 * @return int[] photos that would be deleted from the gallery
 */
function community_plus_purge_gone($ids, $user_id)
{
  $ids = array_values(array_map('intval', $ids));
  if (empty($ids))
  {
    return array();
  }
  $albums = community_plus_photo_albums($ids);
  $elsewhere = array_map('intval', query2array('
SELECT DISTINCT image_id
  FROM '.COMMUNITY_PLUS_TRASH_TABLE.'
  WHERE image_id IN ('.implode(',', $ids).')
    AND user_id <> '.(int)$user_id.'
;', null, 'image_id'));
  return array_values(array_diff($ids, array_keys($albums), $elsewhere));
}

/**
 * Deletes photos for good from the trash of a user (KONZEPT.md 7.5).
 *
 * @param int[] $ids
 * @param int $user_id
 * @return array 'removed' (int[]), 'deleted' (int[]: gone from the gallery)
 */
function community_plus_op_purge($ids, $user_id)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  $ids = array_keys(community_plus_trash_entries($user_id, $ids));
  if (empty($ids))
  {
    return array('removed' => array(), 'deleted' => array());
  }
  $gone = community_plus_purge_gone($ids, $user_id);
  $list = implode(',', $ids);
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_TABLE.' WHERE user_id = '.(int)$user_id.' AND image_id IN ('.$list.');');
  pwg_query('DELETE FROM '.COMMUNITY_PLUS_TRASH_ALBUM_TABLE.' WHERE user_id = '.(int)$user_id.' AND image_id IN ('.$list.');');
  if (!empty($gone))
  {
    delete_elements($gone, true);
    $storage = community_plus_storage_album();
    if ($storage)
    {
      update_category(array($storage));
    }
    invalidate_user_cache();
  }
  return array('removed' => $ids, 'deleted' => $gone);
}

/**
 * Entries that are due (KONZEPT.md 7.5, period of the settings).
 *
 * @param int $days
 * @return array user_id => int[]
 */
function community_plus_due_trash($days)
{
  $query = '
SELECT user_id, image_id
  FROM '.COMMUNITY_PLUS_TRASH_TABLE.'
  WHERE deleted_on < DATE_SUB(NOW(), INTERVAL '.(int)$days.' DAY)
;';
  $due = array();
  foreach (query2array($query) as $row)
  {
    $due[(int)$row['user_id']][] = (int)$row['image_id'];
  }
  return $due;
}

/**
 * At most once a day at a page view: deletes what is due in the trashes.
 * Piwigo has no cron; in a quiet gallery photos go later, never earlier.
 */
function community_plus_trash_housekeeping()
{
  global $conf;

  $today = date('Y-m-d');
  if (isset($conf['community_plus_trash_checked']) and $conf['community_plus_trash_checked'] == $today)
  {
    return;
  }
  conf_update_param('community_plus_trash_checked', $today, true);
  foreach (community_plus_due_trash($conf['community_plus']['trash_days']) as $user_id => $ids)
  {
    community_plus_op_purge($ids, $user_id);
  }
}

/**
 * Hands photos over to another member (KONZEPT.md 5.3).
 *
 * @param int[] $ids allowed photos
 * @param int $user_id recipient
 * @return array image_id => previous added_by
 */
function community_plus_op_transfer($ids, $user_id)
{
  $photos = community_plus_photos($ids);
  $previous = array();
  foreach ($photos as $id => $photo)
  {
    if ((int)$photo['added_by'] == (int)$user_id)
    {
      continue;
    }
    $previous[(int)$id] = (int)$photo['added_by'];
  }
  if (!empty($previous))
  {
    pwg_query('UPDATE '.IMAGES_TABLE.' SET added_by = '.(int)$user_id.' WHERE id IN ('.implode(',', array_keys($previous)).');');
    invalidate_user_cache();
  }
  return $previous;
}
