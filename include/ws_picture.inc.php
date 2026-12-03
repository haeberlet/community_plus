<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Web service of the side panel on the photo page (milestone 4b, KONZEPT.md
 * 5.4, 12.6): title and description of the photo in the current album,
 * author and tags of the photo itself. Removing, deleting and handing over
 * use the methods of the selection mode with one photo.
 */

include_once(COMMUNITY_PLUS_PATH . 'include/actions.inc.php');

/**
 * Registers the methods (called from community_plus_ws_add_methods).
 *
 * @param PwgServer $service
 */
function community_plus_ws_picture_methods(&$service)
{
  $service->addMethod('communityPlus.photo.get', 'community_plus_ws_photo_get',
    array('image_id' => array('type' => WS_TYPE_ID), 'cat_id' => array('type' => WS_TYPE_ID)),
    'Fields of the side panel on the photo page: caption in the album, author, date, tags, contributor, and what the current user may change.');

  $optional = array('default' => null, 'flags' => WS_PARAM_OPTIONAL);
  $service->addMethod('communityPlus.photo.update', 'community_plus_ws_photo_update',
    array(
      'image_id' => array('type' => WS_TYPE_ID),
      'cat_id' => array('type' => WS_TYPE_ID),
      'name' => $optional,
      'comment' => $optional,
      'author' => $optional,
      'tag_ids' => array('default' => null, 'flags' => WS_PARAM_OPTIONAL | WS_PARAM_FORCE_ARRAY, 'type' => WS_TYPE_ID),
      'tags' => array('type' => WS_TYPE_BOOL, 'default' => false, 'info' => 'true to set the tags, also to none'),
      'pwg_token' => array(),
      ),
    'Saves fields of the side panel. Title and description belong to the photo in this album; author and tags to the photo everywhere.',
    null, array('post_only' => true));
}

/**
 * The photo in the album of the page, with the rights of the current user,
 * or an error.
 *
 * @param int $image_id
 * @param int $cat_id
 * @return array|PwgError 'photo' (row), 'role', 'own', 'added' (caption row
 *    or null when the photo is placed in the album), 'rights'
 */
function community_plus_ws_photo_context($image_id, $cat_id)
{
  global $user;

  if (!community_plus_ws_valid_album($cat_id))
  {
    return new PwgError(404, 'Invalid album');
  }
  $photos = community_plus_visible_photos(array($image_id));
  if (!isset($photos[$image_id]) or !in_array($cat_id, $photos[$image_id]['albums']))
  {
    return new PwgError(404, 'Invalid photo');
  }
  $photo = $photos[$image_id];
  $role = community_plus_current_role($cat_id);
  // the pencil from "contribute" on (12.6)
  if (!community_plus_can('edit_own', $role))
  {
    return new PwgError(403, 'Access denied');
  }

  $query = '
SELECT cat_id, name, comment
  FROM '.COMMUNITY_PLUS_ADDED_TABLE.'
  WHERE image_id = '.(int)$image_id.'
;';
  $added = query2array($query, 'cat_id');
  $placed = array_values(array_diff($photo['albums'], array_map('intval', array_keys($added))));
  $own = ($photo['added_by'] == $user['id']);

  return array(
    'photo' => $photo,
    'role' => $role,
    'own' => $own,
    'added' => isset($added[$cat_id]) ? $added[$cat_id] : null,
    'placed' => $placed,
    'rights' => community_plus_edit_rights($own, $role, array_values(community_plus_current_roles($placed)), is_admin()),
    );
}

/**
 * Tags of a photo, or all tags of the gallery, by name.
 *
 * @param int $image_id 0 for all tags
 * @return array[] 'id', 'name'
 */
function community_plus_tag_list($image_id=0)
{
  $query = $image_id
    ? 'SELECT t.id, t.name FROM '.TAGS_TABLE.' AS t INNER JOIN '.IMAGE_TAG_TABLE.' AS it ON it.tag_id = t.id WHERE it.image_id = '.(int)$image_id.';'
    : 'SELECT id, name FROM '.TAGS_TABLE.';';
  $tags = array();
  foreach (query2array($query) as $row)
  {
    $name = html_entity_decode(strip_tags(trigger_change('render_tag_name', $row['name'], $row)), ENT_QUOTES, 'UTF-8');
    $tags[] = array('id' => (int)$row['id'], 'name' => $name);
  }
  usort($tags, function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); });
  return $tags;
}

/**
 * Fields as the side panel shows them.
 *
 * @param array $ctx see community_plus_ws_photo_context()
 * @param int $image_id
 * @return array
 */
function community_plus_ws_photo_fields($ctx, $image_id)
{
  $row = query2array('SELECT file, name, comment, author, date_creation FROM '.IMAGES_TABLE.' WHERE id = '.(int)$image_id.';');
  $row = $row[0];
  $caption = null === $ctx['added'] ? $row : $ctx['added'];
  return array(
    'name' => (string)$caption['name'],
    // the themes show a name from the file without a title
    'file_name' => get_name_from_file($row['file']),
    'comment' => (string)$caption['comment'],
    'author' => (string)$row['author'],
    'date' => empty($row['date_creation']) ? '' : format_date($row['date_creation'], array('day', 'month', 'year', 'time')),
    'tags' => community_plus_tag_list($image_id),
    );
}

/**
 * API method
 */
function community_plus_ws_photo_get($params, &$service)
{
  global $user;

  if ($error = community_plus_ws_guard(array()))
  {
    return $error;
  }
  $image_id = (int)$params['image_id'];
  $ctx = community_plus_ws_photo_context($image_id, (int)$params['cat_id']);
  if ($ctx instanceof PwgError)
  {
    return $ctx;
  }
  $names = community_plus_user_names(array($ctx['photo']['added_by']));

  return array_merge(community_plus_ws_photo_fields($ctx, $image_id), array(
    'original' => community_plus_ws_photo_original($ctx, $image_id),
    'image_id' => $image_id,
    // no tags in the gallery: no field (12.6)
    'all_tags' => community_plus_tag_list(),
    'by' => isset($names[$ctx['photo']['added_by']]) ? $names[$ctx['photo']['added_by']] : '',
    'by_id' => (int)$ctx['photo']['added_by'],
    'can_caption' => $ctx['rights']['caption'],
    'can_photo' => $ctx['rights']['photo'],
    'can_transfer' => ($ctx['own'] or is_admin()),
    'admin_url' => is_admin() ? get_root_url().'admin.php?page=photo-'.$image_id : null,
    ));
}

/**
 * API method
 */
function community_plus_ws_photo_update($params, &$service)
{
  global $conf;

  if ($error = community_plus_ws_guard($params))
  {
    return $error;
  }
  $image_id = (int)$params['image_id'];
  $cat_id = (int)$params['cat_id'];
  $ctx = community_plus_ws_photo_context($image_id, $cat_id);
  if ($ctx instanceof PwgError)
  {
    return $ctx;
  }

  $caption = array();
  foreach (array('name', 'comment') as $key)
  {
    if (null !== $params[$key])
    {
      // Piwigo adds slashes to request variables
      $caption[$key] = community_plus_clean_caption(stripslashes($params[$key]),
        is_admin() and !empty($conf['allow_html_descriptions']), 'name' == $key ? 255 : 0);
    }
  }
  $author = null === $params['author'] ? false : community_plus_clean_author(stripslashes($params['author']));
  $tags = $params['tags'] ? array_values(array_unique(array_map('intval', (array)$params['tag_ids']))) : false;

  if ((!empty($caption) and !$ctx['rights']['caption'])
    or ((false !== $author or false !== $tags) and !$ctx['rights']['photo']))
  {
    return new PwgError(403, 'Access denied');
  }

  $sql = array();
  foreach ($caption as $key => $value)
  {
    $sql[$key] = community_plus_sql_text($value);
  }
  if (!empty($sql))
  {
    if (null === $ctx['added'])
    {
      // placed here: the caption of the core (5.4)
      single_update(IMAGES_TABLE, $sql, array('id' => $image_id));
    }
    else
    {
      single_update(COMMUNITY_PLUS_ADDED_TABLE, $sql, array('image_id' => $image_id, 'cat_id' => $cat_id));
      $ctx['added'] = array_merge($ctx['added'], $caption);
    }
  }
  if (false !== $author)
  {
    single_update(IMAGES_TABLE, array('author' => community_plus_sql_text($author)), array('id' => $image_id));
  }
  if (false !== $tags)
  {
    // only tags that exist; new tags are created by an admin (12.6)
    $known = array_column(community_plus_tag_list(), 'id');
    include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
    set_tags(array_values(array_intersect($tags, $known)), $image_id);
  }
  if (!empty($sql) or false !== $author or false !== $tags)
  {
    pwg_activity('photo', $image_id, 'edit');
  }

  return community_plus_ws_photo_fields($ctx, $image_id);
}

/**
 * In an album the photo was added to: title and description of the
 * original, i.e. the caption of the core, with an album it is placed in
 * that the current user sees (KONZEPT.md 5.4, decided 2026-12-03).
 *
 * @param array $ctx see community_plus_ws_photo_context()
 * @param int $image_id
 * @return array|null 'name', 'comment', 'file_name', 'album' (name, url) or
 *    null when it lies nowhere he sees; null when the photo is placed here
 */
function community_plus_ws_photo_original($ctx, $image_id)
{
  global $user;

  if (null === $ctx['added'])
  {
    return null;
  }
  $row = query2array('SELECT file, name, comment FROM '.IMAGES_TABLE.' WHERE id = '.(int)$image_id.';');
  $row = $row[0];
  $album = null;
  $forbidden = array_map('intval', explode(',', $user['forbidden_categories']));
  $seen = array_values(array_diff($ctx['placed'], $forbidden, array(community_plus_storage_album())));
  if (!empty($seen))
  {
    $found = community_plus_albums(array($seen[0]));
    $a = $found[$seen[0]];
    $album = array(
      'name' => community_plus_plain_name($a['name']),
      'url' => make_picture_url(array(
        'image_id' => (int)$image_id,
        'image_file' => $row['file'],
        'category' => array('id' => (int)$a['id'], 'name' => $a['name'], 'permalink' => $a['permalink']),
        )),
      );
  }
  return array(
    'name' => (string)$row['name'],
    'comment' => (string)$row['comment'],
    'file_name' => get_name_from_file($row['file']),
    'album' => $album,
    );
}
