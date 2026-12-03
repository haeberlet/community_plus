<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Web service of the selection mode (milestone 4a, KONZEPT.md 7, 12.3 to 12.9).
 * The browser only proposes; every method checks the tasks per photo again
 * and answers which photos it handled ("handled"), so that exactly the
 * others stay selected.
 */

include_once(COMMUNITY_PLUS_PATH . 'include/actions.inc.php');

/**
 * Registers the methods (called from community_plus_ws_add_methods).
 *
 * @param PwgServer $service
 */
function community_plus_ws_photo_methods(&$service)
{
  $ids = array('type' => WS_TYPE_ID, 'flags' => WS_PARAM_FORCE_ARRAY);
  $post = array('post_only' => true);

  $service->addMethod('communityPlus.albums.targets', 'community_plus_ws_albums_targets',
    array(),
    'Albums of the album picker: all albums the current user sees, with his role, the album picture and the recent targets.');

  $service->addMethod('communityPlus.members.list', 'community_plus_ws_members_list',
    array(),
    'Members a photo can be handed over to, without the current user.');

  $service->addMethod('communityPlus.images.add', 'community_plus_ws_images_add',
    array('image_ids' => $ids, 'cat_id' => array('type' => WS_TYPE_ID), 'from_cat_id' => array('type' => WS_TYPE_INT, 'default' => 0), 'pwg_token' => array()),
    'Adds photos to an album, with the caption they have in the album they come from.', null, $post);

  $service->addMethod('communityPlus.images.move', 'community_plus_ws_images_move',
    array('image_ids' => $ids, 'cat_id' => array('type' => WS_TYPE_ID), 'to_cat_id' => array('type' => WS_TYPE_ID), 'pwg_token' => array()),
    'Moves photos from an album to another one.', null, $post);

  $service->addMethod('communityPlus.images.remove', 'community_plus_ws_images_remove',
    array('image_ids' => $ids, 'cat_id' => array('type' => WS_TYPE_ID), 'pwg_token' => array()),
    'Removes photos from one album, without the trash.', null, $post);

  $service->addMethod('communityPlus.images.delete', 'community_plus_ws_images_delete',
    array('image_ids' => $ids, 'pwg_token' => array()),
    'Deletes own photos (admins: any) from all albums the current user has a role in, into his trash.', null, $post);

  $service->addMethod('communityPlus.images.transfer', 'community_plus_ws_images_transfer',
    array('image_ids' => $ids, 'user_id' => array('type' => WS_TYPE_ID), 'force' => array('type' => WS_TYPE_BOOL, 'default' => false), 'pwg_token' => array()),
    'Hands photos over to another member. Without "force", answers first if the member cannot see some of them.', null, $post);

  $service->addMethod('communityPlus.trash.restore', 'community_plus_ws_trash_restore',
    array('image_ids' => $ids, 'pwg_token' => array()),
    'Puts photos from the trash of the current user back into their albums.', null, $post);

  $service->addMethod('communityPlus.trash.purge', 'community_plus_ws_trash_purge',
    array('image_ids' => $ids, 'preview' => array('type' => WS_TYPE_BOOL, 'default' => false), 'pwg_token' => array()),
    'Deletes photos from the trash for good; photos in no other album are deleted from the gallery. "preview" only counts.', null, $post);

  $service->addMethod('communityPlus.undo', 'community_plus_ws_undo',
    array('undo_id' => array(), 'pwg_token' => array()),
    'Undoes the last action of the current user (add, move, remove, delete, restore, hand over).', null, $post);
}

// +-----------------------------------------------------------------------+
// | Helpers                                                               |
// +-----------------------------------------------------------------------+

/**
 * Token and a logged-in member.
 *
 * @param array $params
 * @return PwgError|null
 */
function community_plus_ws_guard($params)
{
  global $user;

  if (isset($params['pwg_token']) and get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, 'Invalid security token');
  }
  if (is_a_guest() or 'generic' == $user['status'])
  {
    return new PwgError(401, 'Access denied');
  }
  return null;
}

/**
 * Album that exists and is not the storage album.
 *
 * @param int $cat_id
 * @return bool
 */
function community_plus_ws_valid_album($cat_id)
{
  return count(community_plus_albums(array($cat_id))) > 0 and (int)$cat_id != community_plus_storage_album();
}

/**
 * Photos the current user sees, with their albums: in an album he may open,
 * or in no album at all while not in a trash, own ones ("Meine Fotos") or
 * for admins any ("Alle Fotos", KONZEPT.md 7.2).
 *
 * @param int[] $ids
 * @return array id => photo row with 'albums' (int[], without the storage album)
 */
function community_plus_visible_photos($ids)
{
  global $user;

  $rows = community_plus_photos($ids);
  $albums = community_plus_photo_albums(array_keys($rows));
  $loose = array_values(array_diff(array_map('intval', array_keys($rows)), array_keys($albums)));
  $trashed = array_flip(community_plus_in_trash($loose));
  $forbidden = array_map('intval', explode(',', $user['forbidden_categories']));
  $level = isset($user['level']) ? (int)$user['level'] : 0;
  // in the order of the request, i.e. of the page: new links get their
  // place in the manual order in this order
  $photos = array();
  foreach (array_unique(array_map('intval', (array)$ids)) as $id)
  {
    if (!isset($rows[$id]))
    {
      continue;
    }
    $in = isset($albums[$id]) ? $albums[$id] : array();
    $seen = empty($in)
      ? (!isset($trashed[$id]) and ($rows[$id]['added_by'] == $user['id'] or is_admin()))
      : community_plus_sees_photo($in, $forbidden, $rows[$id]['level'], $level);
    if ($seen)
    {
      $photos[$id] = $rows[$id];
      $photos[$id]['albums'] = $in;
    }
  }
  return $photos;
}

/**
 * Name of an album as plain text.
 *
 * @param string $name
 * @return string
 */
function community_plus_plain_name($name)
{
  return html_entity_decode(strip_tags(trigger_change('render_category_name', $name, 'community_plus')), ENT_QUOTES, 'UTF-8');
}

/**
 * Name and address of an album for the messages.
 *
 * @param int $cat_id
 * @return array|null 'id', 'name', 'url'
 */
function community_plus_ws_album_ref($cat_id)
{
  $albums = community_plus_albums(array($cat_id));
  if (empty($albums))
  {
    return null;
  }
  $album = $albums[(int)$cat_id];
  return array(
    'id' => $album['id'],
    'name' => community_plus_plain_name($album['name']),
    'url' => make_index_url(array('category' => array('id' => $album['id'], 'name' => $album['name'], 'permalink' => $album['permalink']))),
    );
}

/**
 * Remembers the last action of the user for "Undo" (12.3); a new action
 * replaces it.
 *
 * @param array|null $action
 * @return string|null id the browser sends back
 */
function community_plus_set_undo($action)
{
  if (null === $action)
  {
    pwg_unset_session_var('community_plus_undo');
    return null;
  }
  $action['undo_id'] = generate_key(16);
  pwg_set_session_var('community_plus_undo', json_encode($action));
  return $action['undo_id'];
}

// +-----------------------------------------------------------------------+
// | Album picker and members                                              |
// +-----------------------------------------------------------------------+

/**
 * API method
 */
function community_plus_ws_albums_targets($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }

  $forbidden = array_filter(array_map('intval', explode(',', $user['forbidden_categories'])));
  $storage = community_plus_storage_album();
  $hidden = array_merge($forbidden, $storage ? array($storage) : array());
  $query = '
SELECT id, name, id_uppercat, representative_picture_id
  FROM '.CATEGORIES_TABLE.'
  '.(empty($hidden) ? '' : 'WHERE id NOT IN ('.implode(',', $hidden).')').'
  ORDER BY global_rank
;';
  $rows = query2array($query);
  $ids = array_map(function ($r) { return (int)$r['id']; }, $rows);
  $roles = community_plus_current_roles($ids);

  $cache = array();
  $query = '
SELECT cat_id, count_images, user_representative_picture_id
  FROM '.USER_CACHE_CATEGORIES_TABLE.'
  WHERE user_id = '.(int)$user['id'].'
;';
  foreach (query2array($query) as $row)
  {
    $cache[(int)$row['cat_id']] = $row;
  }

  $pictures = array();
  foreach ($rows as $row)
  {
    $id = (int)$row['id'];
    if (!isset($cache[$id]) or 0 == $cache[$id]['count_images'])
    {
      continue;
    }
    $pic = !empty($cache[$id]['user_representative_picture_id']) ? $cache[$id]['user_representative_picture_id'] : $row['representative_picture_id'];
    if (!empty($pic))
    {
      $pictures[$id] = (int)$pic;
    }
  }
  $thumbs = array();
  if (!empty($pictures))
  {
    $query = '
SELECT id, path, representative_ext, width, height, rotation
  FROM '.IMAGES_TABLE.'
  WHERE id IN ('.implode(',', array_unique($pictures)).')
;';
    $images = query2array($query, 'id');
    foreach ($pictures as $cat_id => $pic)
    {
      if (isset($images[$pic]))
      {
        $thumbs[$cat_id] = DerivativeImage::url(IMG_SQUARE, $images[$pic]);
      }
    }
  }

  $albums = array();
  foreach ($rows as $row)
  {
    $id = (int)$row['id'];
    $albums[] = array(
      'id' => $id,
      'name' => community_plus_plain_name($row['name']),
      'parent' => empty($row['id_uppercat']) ? 0 : (int)$row['id_uppercat'],
      'role' => isset($roles[$id]) ? (int)$roles[$id] : 0,
      'thumb' => isset($thumbs[$id]) ? $thumbs[$id] : null,
      'empty' => (!isset($cache[$id]) or 0 == $cache[$id]['count_images']),
      );
  }

  $home = community_plus_home_of($user['id']);
  $recent = userprefs_get_param('community_plus_recent', array());
  return array(
    'albums' => $albums,
    'recent' => array_values(array_intersect(array_map('intval', is_array($recent) ? $recent : array()), $ids)),
    'home' => in_array($home, $ids) ? $home : 0,
    );
}

/**
 * API method
 */
function community_plus_ws_members_list($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $list = array();
  foreach (community_plus_members() as $id => $name)
  {
    if ($id != $user['id'])
    {
      $list[] = array('id' => (int)$id, 'name' => $name);
    }
  }
  return array('members' => $list);
}

// +-----------------------------------------------------------------------+
// | Actions                                                               |
// +-----------------------------------------------------------------------+

/**
 * API method
 */
function community_plus_ws_images_add($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $target = (int)$params['cat_id'];
  if (!community_plus_ws_valid_album($target))
  {
    return new PwgError(404, 'Invalid album');
  }
  $role = community_plus_current_role($target);

  $allowed = array();
  foreach (community_plus_visible_photos($params['image_ids']) as $id => $photo)
  {
    if (community_plus_can_add_to($photo['added_by'] == $user['id'], $role))
    {
      $allowed[] = (int)$id;
    }
  }
  if (empty($allowed))
  {
    return new PwgError(403, 'Access denied');
  }

  // the caption is copied from the album the photos come from, only if the
  // user may open it
  $from = (int)$params['from_cat_id'];
  if ($from and in_array($from, array_map('intval', explode(',', $user['forbidden_categories']))))
  {
    $from = 0;
  }
  $new = community_plus_op_add($allowed, $target, $from);
  userprefs_update_param('community_plus_recent', community_plus_push_recent(userprefs_get_param('community_plus_recent', array()), $target));
  $undo = community_plus_set_undo(empty($new) ? null : array('type' => 'add', 'cat' => $target, 'ids' => $new));

  return array(
    'handled' => $allowed,
    'added' => count($new),
    'already' => count($allowed) - count($new),
    'album' => community_plus_ws_album_ref($target),
    'undo_id' => $undo,
    );
}

/**
 * API method
 */
function community_plus_ws_images_move($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $from = (int)$params['cat_id'];
  $to = (int)$params['to_cat_id'];
  if ($from == $to or !community_plus_ws_valid_album($from) or !community_plus_ws_valid_album($to))
  {
    return new PwgError(404, 'Invalid album');
  }
  $role_from = community_plus_current_role($from);
  $role_to = community_plus_current_role($to);

  $allowed = array();
  foreach (community_plus_visible_photos($params['image_ids']) as $id => $photo)
  {
    $own = ($photo['added_by'] == $user['id']);
    $actions = community_plus_photo_actions($own, $role_from, is_admin(), in_array($from, $photo['albums']));
    if ($actions['move'] and community_plus_can_add_to($own, $role_to) and (int)$photo['storage_category_id'] != $from)
    {
      $allowed[] = (int)$id;
    }
  }
  if (empty($allowed))
  {
    return new PwgError(403, 'Access denied');
  }

  $snapshot = community_plus_link_snapshot($allowed, $from);
  $result = community_plus_op_move($allowed, $from, $to);
  userprefs_update_param('community_plus_recent', community_plus_push_recent(userprefs_get_param('community_plus_recent', array()), $to));
  $undo = community_plus_set_undo(array('type' => 'move', 'from' => $from, 'to' => $to, 'moved' => $result['moved'], 'snapshot' => $snapshot));

  return array(
    'handled' => $allowed,
    'moved' => count($result['moved']),
    'already' => count($result['was_there']),
    'album' => community_plus_ws_album_ref($to),
    'undo_id' => $undo,
    );
}

/**
 * User names of contributors.
 *
 * @param int[] $user_ids
 * @return array user_id => name
 */
function community_plus_user_names($user_ids)
{
  global $conf;

  $user_ids = array_values(array_unique(array_filter(array_map('intval', $user_ids))));
  if (empty($user_ids))
  {
    return array();
  }
  $query = '
SELECT '.$conf['user_fields']['id'].' AS id, '.$conf['user_fields']['username'].' AS name
  FROM '.USERS_TABLE.'
  WHERE '.$conf['user_fields']['id'].' IN ('.implode(',', $user_ids).')
;';
  return query2array($query, 'id', 'name');
}

/**
 * API method
 */
function community_plus_ws_images_remove($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $cat_id = (int)$params['cat_id'];
  if (!community_plus_ws_valid_album($cat_id))
  {
    return new PwgError(404, 'Invalid album');
  }
  $role = community_plus_current_role($cat_id);

  $photos = community_plus_visible_photos($params['image_ids']);
  $allowed = array();
  foreach ($photos as $id => $photo)
  {
    $actions = community_plus_photo_actions($photo['added_by'] == $user['id'], $role, is_admin(), in_array($cat_id, $photo['albums']));
    if ($actions['remove'] and (int)$photo['storage_category_id'] != $cat_id)
    {
      $allowed[] = (int)$id;
    }
  }
  if (empty($allowed))
  {
    return new PwgError(403, 'Access denied');
  }

  $snapshot = community_plus_link_snapshot($allowed, $cat_id);
  $result = community_plus_op_remove($allowed, $cat_id);
  $undo = community_plus_set_undo(empty($result['removed']) ? null : array('type' => 'remove', 'cat' => $cat_id, 'snapshot' => $snapshot));

  // photos in no album afterwards stay in "Meine Fotos" of their contributor (7.3)
  $loose_own = 0;
  $contributors = array();
  foreach ($result['loose'] as $id)
  {
    if ($photos[$id]['added_by'] == $user['id'])
    {
      $loose_own++;
    }
    else
    {
      $contributors[] = (int)$photos[$id]['added_by'];
    }
  }
  $names = community_plus_user_names($contributors);
  return array(
    'handled' => $allowed,
    'removed' => count($result['removed']),
    'loose' => count($result['loose']),
    'loose_own' => $loose_own,
    'loose_name' => 1 == count(array_unique($contributors)) && isset($names[$contributors[0]]) ? $names[$contributors[0]] : null,
    'album' => community_plus_ws_album_ref($cat_id),
    'undo_id' => $undo,
    );
}

/**
 * API method
 */
function community_plus_ws_images_delete($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }

  $allowed = array();
  foreach (community_plus_visible_photos($params['image_ids']) as $id => $photo)
  {
    $actions = community_plus_photo_actions($photo['added_by'] == $user['id'], 0, is_admin(), false);
    if ($actions['delete'])
    {
      $allowed[] = (int)$id;
    }
  }
  if (empty($allowed))
  {
    return new PwgError(403, 'Access denied');
  }

  $result = community_plus_op_delete($allowed, $user['id'], is_admin());
  $undo = community_plus_set_undo(empty($result['deleted']) ? null
    : array('type' => 'delete', 'taken' => $result['taken'], 'previous' => array_intersect_key($result['previous'], $result['taken'])));

  return array(
    'handled' => $result['deleted'],
    'deleted' => count($result['deleted']),
    'copies' => $result['copies'],
    'undo_id' => $undo,
    );
}

/**
 * Photos a user cannot see: privacy level, and albums he may not open.
 *
 * @param array $photos see community_plus_visible_photos()
 * @param int $user_id
 * @return int[]
 */
function community_plus_hidden_for($photos, $user_id)
{
  $status = community_plus_user_status($user_id);
  $forbidden = array_map('intval', explode(',', calculate_permissions($user_id, $status)));
  $level = query2array('SELECT level FROM '.USER_INFOS_TABLE.' WHERE user_id = '.(int)$user_id.';', null, 'level');
  $level = empty($level) ? 0 : (int)$level[0];
  if (in_array($status, array('admin', 'webmaster')))
  {
    $level = max($level, 8);
  }

  $hidden = array();
  foreach ($photos as $id => $photo)
  {
    // a photo in no album: the new contributor finds it in "Meine Fotos"
    if (!empty($photo['albums']) and !community_plus_sees_photo($photo['albums'], $forbidden, $photo['level'], $level))
    {
      $hidden[] = (int)$id;
    }
  }
  return $hidden;
}

/**
 * API method
 */
function community_plus_ws_images_transfer($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $recipient = (int)$params['user_id'];
  $members = community_plus_members();
  if ($recipient == $user['id'] or !isset($members[$recipient]))
  {
    return new PwgError(404, 'Invalid member');
  }

  $photos = array();
  foreach (community_plus_visible_photos($params['image_ids']) as $id => $photo)
  {
    if ($photo['added_by'] == $user['id'] or is_admin())
    {
      $photos[$id] = $photo;
    }
  }
  if (empty($photos))
  {
    return new PwgError(403, 'Access denied');
  }

  if (!$params['force'])
  {
    $hidden = community_plus_hidden_for($photos, $recipient);
    if (!empty($hidden))
    {
      return array('confirm' => 'hidden', 'hidden' => count($hidden), 'total' => count($photos), 'name' => $members[$recipient]);
    }
  }

  $previous = community_plus_op_transfer(array_keys($photos), $recipient);
  $undo = community_plus_set_undo(empty($previous) ? null : array('type' => 'transfer', 'to' => $recipient, 'previous' => $previous));

  return array(
    'handled' => array_map('intval', array_keys($photos)),
    'transferred' => count($photos),
    'name' => $members[$recipient],
    'undo_id' => $undo,
    );
}

/**
 * API method
 */
function community_plus_ws_trash_restore($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $result = community_plus_op_restore($params['image_ids'], $user['id']);
  if (empty($result['restored']))
  {
    return new PwgError(404, 'Not in the trash');
  }
  $undo = community_plus_set_undo(array('type' => 'restore', 'back' => $result['back'], 'entries' => array_intersect_key($result['entries'], $result['back'])));

  $albums = array();
  foreach ($result['albums'] as $cat_id => $count)
  {
    $ref = community_plus_ws_album_ref($cat_id);
    if (null !== $ref)
    {
      $ref['count'] = $count;
      $albums[] = $ref;
    }
  }
  return array(
    'handled' => $result['restored'],
    'albums' => $albums,
    'gone' => array_map('community_plus_plain_name', $result['gone']),
    'norole' => array_map('community_plus_plain_name', $result['norole']),
    'own' => $result['own'],
    'undo_id' => $undo,
    );
}

/**
 * API method
 */
function community_plus_ws_trash_purge($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $ids = array_keys(community_plus_trash_entries($user['id'], $params['image_ids']));
  if (empty($ids))
  {
    return new PwgError(404, 'Not in the trash');
  }

  if ($params['preview'])
  {
    return array(
      'count' => count($ids),
      'gone' => count(community_plus_purge_gone($ids, $user['id'])),
      );
  }

  $result = community_plus_op_purge($ids, $user['id']);
  community_plus_set_undo(null);
  return array(
    'handled' => $result['removed'],
    'deleted' => count($result['deleted']),
    );
}

/**
 * API method
 */
function community_plus_ws_undo($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $stored = pwg_get_session_var('community_plus_undo');
  $action = empty($stored) ? null : json_decode($stored, true);
  if (!is_array($action) or $action['undo_id'] !== (string)$params['undo_id'])
  {
    return new PwgError(410, 'Nothing to undo');
  }
  pwg_unset_session_var('community_plus_undo');

  switch ($action['type'])
  {
    case 'add':
      community_plus_op_unlink($action['ids'], $action['cat']);
      break;

    case 'move':
      $albums = community_plus_photo_albums($action['moved']);
      $back = array();
      foreach ($action['moved'] as $id)
      {
        if (isset($albums[$id]) and in_array((int)$action['to'], $albums[$id]))
        {
          $back[] = (int)$id;
        }
      }
      if (!empty($back))
      {
        community_plus_op_unlink($back, $action['to']);
      }
      $snapshot = array();
      foreach ($action['snapshot'] as $id => $link)
      {
        $snapshot[(int)$id] = $link;
      }
      community_plus_link_restore($snapshot, $action['from']);
      community_plus_after_links(array($action['from'], $action['to']), array_keys($snapshot));
      break;

    case 'remove':
      $snapshot = array();
      foreach ($action['snapshot'] as $id => $link)
      {
        $snapshot[(int)$id] = $link;
      }
      community_plus_link_restore($snapshot, $action['cat']);
      community_plus_after_links(array($action['cat']), array_keys($snapshot));
      break;

    case 'delete':
      community_plus_undo_delete($action['taken'], $action['previous'], $user['id']);
      break;

    case 'restore':
      community_plus_undo_restore($action['back'], $action['entries'], $user['id']);
      break;

    case 'album_move':
      include_once(COMMUNITY_PLUS_PATH.'include/ws_album.inc.php');
      community_plus_undo_album_move($action);
      break;

    case 'transfer':
      foreach ($action['previous'] as $id => $previous)
      {
        pwg_query('
UPDATE '.IMAGES_TABLE.'
  SET added_by = '.(int)$previous.'
  WHERE id = '.(int)$id.'
    AND added_by = '.(int)$action['to'].'
;');
      }
      include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
      invalidate_user_cache();
      break;
  }
  return array('type' => $action['type']);
}
