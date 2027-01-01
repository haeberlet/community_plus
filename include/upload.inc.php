<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Upload into the current album (milestone 3, KONZEPT.md 6 and 12.5). The
 * browser sends each file in chunks, one file after the other, sorted by
 * the original file name; the core appends every new photo at the end of the
 * manual order, so the order of the export from Lightroom is kept.
 */

define('COMMUNITY_PLUS_CHUNK_SIZE', 4 * 1024 * 1024);

/**
 * Adds an existing photo to an album as "added" (KONZEPT.md 5.4): the
 * caption shown at the place where the photo lies is copied into the album
 * and is independent from then on.
 *
 * @param int $image_id
 * @param int $cat_id
 */
function community_plus_add_to_album($image_id, $cat_id)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
  include_once(PHPWG_ROOT_PATH.'include/functions_rate.inc.php');

  $rows = query2array('SELECT name, comment FROM '.IMAGES_TABLE.' WHERE id = '.(int)$image_id.';');
  if (empty($rows))
  {
    return;
  }
  associate_images_to_categories(array((int)$image_id), array((int)$cat_id));
  // single_insert() does not escape values
  single_insert(COMMUNITY_PLUS_ADDED_TABLE, array(
    'image_id' => (int)$image_id,
    'cat_id' => (int)$cat_id,
    'name' => null === $rows[0]['name'] ? null : pwg_db_real_escape_string($rows[0]['name']),
    'comment' => null === $rows[0]['comment'] ? null : pwg_db_real_escape_string($rows[0]['comment']),
    ), array('ignore' => true));
  update_rating_score(array((int)$image_id));
  invalidate_user_cache();
}

/**
 * Photo with the same file content, by the checksum of the original file
 * (own table, survives the conversion to WebP, NOTES.md P10) or by the
 * checksum of the core.
 *
 * @param string $md5
 * @return array|null 'id', 'added_by', 'username'
 */
function community_plus_find_duplicate($md5)
{
  global $conf;

  $md5 = pwg_db_real_escape_string($md5);
  $query = '
SELECT i.id, i.added_by, u.'.$conf['user_fields']['username'].' AS username
  FROM '.IMAGES_TABLE.' AS i
    LEFT JOIN '.USERS_TABLE.' AS u ON u.'.$conf['user_fields']['id'].' = i.added_by
  WHERE i.md5sum = \''.$md5.'\'
    OR i.id IN (SELECT image_id FROM '.COMMUNITY_PLUS_CHECKSUM_TABLE.' WHERE md5sum = \''.$md5.'\')
  ORDER BY i.id
  LIMIT 1
;';
  $rows = query2array($query);
  return empty($rows) ? null : $rows[0];
}

/**
 * Reads the XMP packet at the beginning of a file.
 *
 * @param string $path
 * @return string
 */
function community_plus_read_xmp($path)
{
  $head = @file_get_contents($path, false, null, 0, 512 * 1024);
  if (false === $head)
  {
    return '';
  }
  $start = strpos($head, '<x:xmpmeta');
  $end = strpos($head, '</x:xmpmeta>');
  if (false === $start or false === $end or $end < $start)
  {
    return '';
  }
  return substr($head, $start, $end - $start + strlen('</x:xmpmeta>'));
}

/**
 * API method
 * Receives one chunk of a file; the last chunk adds the photo.
 * @param mixed[] $params
 *    @option int cat_id
 *    @option string name original file name
 *    @option string upload_id identifier of this file, chosen by the browser
 *    @option int chunk
 *    @option int chunks
 *    @option string pwg_token
 */
function community_plus_ws_images_upload($params, &$service)
{
  global $user, $conf;

  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, 'Invalid security token');
  }
  if (is_a_guest() or 'generic' == $user['status'])
  {
    return new PwgError(401, 'Access denied');
  }

  $cat_id = (int)$params['cat_id'];
  if (empty(community_plus_albums(array($cat_id))))
  {
    return new PwgError(404, 'Invalid album');
  }
  $role = community_plus_current_role($cat_id);
  if ($cat_id == community_plus_storage_album() or !community_plus_can('upload', $role))
  {
    return new PwgError(403, 'Access denied');
  }

  $upload_id = (string)$params['upload_id'];
  $chunk = (int)$params['chunk'];
  $chunks = (int)$params['chunks'];
  if (!community_plus_valid_upload_id($upload_id) or $chunks < 1 or $chunk < 0 or $chunk >= $chunks)
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'Invalid upload');
  }

  $name = basename(stripslashes((string)$params['name']));
  if (!in_array(strtolower(get_extension($name)), $conf['picture_ext']))
  {
    return array('status' => 'skipped', 'reason' => 'format');
  }
  if (empty($_FILES['file']['tmp_name']) or !is_uploaded_file($_FILES['file']['tmp_name']))
  {
    return array('status' => 'failed', 'reason' => 'transfer');
  }

  include_once(PHPWG_ROOT_PATH.'admin/include/functions_upload.inc.php');
  $buffer = $conf['upload_dir'].'/buffer';
  if (!mkgetdir($buffer, MKGETDIR_DEFAULT & ~MKGETDIR_DIE_ON_ERROR))
  {
    return array('status' => 'failed', 'reason' => 'storage');
  }
  $part = $buffer.'/community_plus-'.(int)$user['id'].'-'.$upload_id.'.part';

  $data = file_get_contents($_FILES['file']['tmp_name']);
  if (false === $data or false === file_put_contents($part, $data, 0 == $chunk ? 0 : FILE_APPEND))
  {
    @unlink($part);
    return array('status' => 'failed', 'reason' => 'storage');
  }
  if ($chunk < $chunks - 1)
  {
    return array('status' => 'chunk');
  }

  // last chunk: the whole file is there
  $size = @getimagesize($part);
  if (false === $size)
  {
    @unlink($part);
    return array('status' => 'skipped', 'reason' => 'invalid');
  }
  // the same check as add_uploaded_file() of Piwigo 17 (finfo), before it
  // can end the request with an error
  $mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $part) : $size['mime'];
  $types = isset($conf['mime_types_for_ext']) ? $conf['mime_types_for_ext'] : null;
  if (!community_plus_extension_fits($name, $mime, $types))
  {
    @unlink($part);
    return array('status' => 'skipped', 'reason' => 'mismatch');
  }
  $md5 = md5_file($part);

  $duplicate = community_plus_find_duplicate($md5);
  if (null !== $duplicate)
  {
    @unlink($part);
    $in_album = count(query2array('
SELECT 1 FROM '.IMAGE_CATEGORY_TABLE.'
  WHERE image_id = '.(int)$duplicate['id'].' AND category_id = '.$cat_id.'
;')) > 0;
    $decision = community_plus_duplicate_decision($in_album, $duplicate['added_by'] == $user['id'], $role);
    if ('add' == $decision)
    {
      community_plus_add_to_album($duplicate['id'], $cat_id);
      return array('status' => 'added', 'image_id' => (int)$duplicate['id']);
    }
    return array(
      'status' => 'skipped',
      'reason' => 'already_here' == $decision ? 'already_here' : 'exists',
      'by' => (string)$duplicate['username'],
      );
  }

  $title = community_plus_xmp_title(community_plus_read_xmp($part));

  // add_uploaded_file() moves the file, reads EXIF/IPTC and fires the event
  // on which Modern Formats converts to WebP; "added_by" is the current user
  $image_id = add_uploaded_file($part, $name, array($cat_id), 0, null, $md5);
  @unlink($part);

  // With the "lounge" of the core, new photos reach their album only when
  // the lounge is emptied, normally by pwg.images.uploadCompleted, which
  // Community Plus does not call (KONZEPT.md 6). Empty it after each photo,
  // so that it is in the album at once and in the order of the upload.
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
  empty_lounge();

  single_insert(COMMUNITY_PLUS_CHECKSUM_TABLE, array('image_id' => (int)$image_id, 'md5sum' => $md5));

  // the core takes title, description and author from EXIF/IPTC as they
  // are; members' files get the same cleaning as typed text
  $rows = query2array('SELECT name, comment, author FROM '.IMAGES_TABLE.' WHERE id = '.(int)$image_id.';');
  if (!empty($rows))
  {
    $clean = array(
      'name' => community_plus_clean_caption((string)$rows[0]['name'], false, 255),
      'comment' => community_plus_clean_caption((string)$rows[0]['comment'], false),
      'author' => community_plus_clean_author((string)$rows[0]['author']),
      );
    $update = array();
    foreach ($clean as $key => $value)
    {
      if ($value !== (null === $rows[0][$key] ? null : (string)$rows[0][$key]) and !(null === $value and '' === (string)$rows[0][$key]))
      {
        $update[$key] = null === $value ? null : pwg_db_real_escape_string($value);
      }
    }
    if (!empty($update))
    {
      single_update(IMAGES_TABLE, $update, array('id' => (int)$image_id));
    }
  }

  if (null !== $title)
  {
    // the core puts the file name as title when the file has none in EXIF/IPTC
    $rows = query2array('SELECT name FROM '.IMAGES_TABLE.' WHERE id = '.(int)$image_id.';');
    if (!empty($rows) and in_array((string)$rows[0]['name'], array('', get_name_from_file($name), community_plus_no_quotes(get_name_from_file($name))), true))
    {
      single_update(IMAGES_TABLE, array('name' => pwg_db_real_escape_string(community_plus_clean_caption($title, false, 255))), array('id' => (int)$image_id));
    }
  }

  return array('status' => 'uploaded', 'image_id' => (int)$image_id);
}
