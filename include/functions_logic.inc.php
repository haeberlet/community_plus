<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Pure business rules of Community Plus: no database, no globals, no Piwigo
 * functions. Everything here is covered by tests/run.php.
 *
 * Terms (KONZEPT.md, section 5):
 * - roles at albums, ascending, each contains the one before:
 *   contribute < edit < manage < owner
 * - subjects: a user ("u:<id>"), a group ("g:<id>"), or "all" (all members)
 * - acl: array(cat_id => array(subject_key => role)), only explicit entries
 * - chain: the album ids from the top album down to the album itself
 */

define('COMMUNITY_PLUS_ROLE_NONE', 0);
define('COMMUNITY_PLUS_ROLE_CONTRIBUTE', 1);
define('COMMUNITY_PLUS_ROLE_EDIT', 2);
define('COMMUNITY_PLUS_ROLE_MANAGE', 3);
define('COMMUNITY_PLUS_ROLE_OWNER', 4);

define('COMMUNITY_PLUS_SUBJECT_ALL', 'all');

/**
 * Role needed for each task (KONZEPT.md 5.2). The code always checks tasks,
 * never roles.
 *
 * @return int[] task => role
 */
function community_plus_tasks()
{
  return array(
    'upload' => COMMUNITY_PLUS_ROLE_CONTRIBUTE,
    'create_subalbum' => COMMUNITY_PLUS_ROLE_CONTRIBUTE,
    'add_own' => COMMUNITY_PLUS_ROLE_CONTRIBUTE,
    'edit_own' => COMMUNITY_PLUS_ROLE_CONTRIBUTE,
    'delete_own' => COMMUNITY_PLUS_ROLE_CONTRIBUTE,
    'edit_others' => COMMUNITY_PLUS_ROLE_EDIT,
    'add_others' => COMMUNITY_PLUS_ROLE_MANAGE,
    'delete_others' => COMMUNITY_PLUS_ROLE_MANAGE,
    'edit_album' => COMMUNITY_PLUS_ROLE_MANAGE,
    'move_album' => COMMUNITY_PLUS_ROLE_OWNER,
    'delete_album' => COMMUNITY_PLUS_ROLE_OWNER,
    'manage_rights' => COMMUNITY_PLUS_ROLE_OWNER,
    );
}

/**
 * @param string $task
 * @param int $role effective role of the user at the album
 * @return bool false for unknown tasks
 */
function community_plus_can($task, $role)
{
  $tasks = community_plus_tasks();
  if (!isset($tasks[$task]))
  {
    return false;
  }
  return (int)$role >= $tasks[$task];
}

/**
 * @param int $role
 * @return bool
 */
function community_plus_valid_role($role)
{
  return is_int($role) and $role >= COMMUNITY_PLUS_ROLE_CONTRIBUTE and $role <= COMMUNITY_PLUS_ROLE_OWNER;
}

/**
 * Key of a subject, as used in the acl arrays.
 *
 * @param string $type 'user', 'group' or 'all'
 * @param int $id ignored for 'all'
 * @return string|null null for an unknown type
 */
function community_plus_subject_key($type, $id=0)
{
  switch ($type)
  {
    case 'user': return 'u:'.(int)$id;
    case 'group': return 'g:'.(int)$id;
    case 'all': return COMMUNITY_PLUS_SUBJECT_ALL;
  }
  return null;
}

/**
 * Splits a subject key into type and id.
 *
 * @param string $key
 * @return array|null array('type' => ..., 'id' => ...)
 */
function community_plus_parse_subject($key)
{
  if (COMMUNITY_PLUS_SUBJECT_ALL === $key)
  {
    return array('type' => 'all', 'id' => 0);
  }
  if (is_string($key) and preg_match('/^([ug]):([1-9][0-9]*)$/', $key, $m))
  {
    return array('type' => 'u' == $m[1] ? 'user' : 'group', 'id' => (int)$m[2]);
  }
  return null;
}

/**
 * The subjects a user acts as: himself, his groups, and "all members" if he
 * is a member.
 *
 * @param int $user_id
 * @param int[] $group_ids
 * @param bool $is_member
 * @return string[]
 */
function community_plus_user_subjects($user_id, $group_ids, $is_member)
{
  $subjects = array(community_plus_subject_key('user', $user_id));
  foreach ($group_ids as $group_id)
  {
    $subjects[] = community_plus_subject_key('group', $group_id);
  }
  if ($is_member)
  {
    $subjects[] = COMMUNITY_PLUS_SUBJECT_ALL;
  }
  return $subjects;
}

/**
 * Effective role of a user at an album: the highest role over the album and
 * its parents, over all subjects of the user (KONZEPT.md 5.1). No denials,
 * no interrupted inheritance. The storage album of photos without album
 * and of deleted photos inherits nothing and gives no rights (7.8).
 *
 * @param int[] $chain album ids, top album first, the album itself last
 * @param array $acl cat_id => (subject_key => role)
 * @param string[] $subjects
 * @param bool $is_trash the storage album (7.8)
 * @return array 'role' and 'source' (album of the deciding entry, nearest one on a tie, or null)
 */
function community_plus_effective_role($chain, $acl, $subjects, $is_trash=false)
{
  $best = array('role' => COMMUNITY_PLUS_ROLE_NONE, 'source' => null);
  if ($is_trash)
  {
    return $best;
  }

  foreach ($chain as $cat_id)
  {
    if (empty($acl[$cat_id]))
    {
      continue;
    }
    foreach ($subjects as $subject)
    {
      if (isset($acl[$cat_id][$subject]) and $acl[$cat_id][$subject] >= $best['role'])
      {
        $best = array('role' => (int)$acl[$cat_id][$subject], 'source' => (int)$cat_id);
      }
    }
  }
  return $best;
}

/**
 * Entries inherited by an album from its parents, for the rights dialog:
 * per subject the highest role, with the album it comes from (the nearest
 * one on a tie).
 *
 * @param int[] $chain album ids, top album first, the album itself last
 * @param array $acl cat_id => (subject_key => role)
 * @return array subject_key => array('role' => int, 'source' => cat_id)
 */
function community_plus_inherited_entries($chain, $acl)
{
  $inherited = array();
  $parents = array_slice($chain, 0, -1);
  foreach ($parents as $cat_id)
  {
    if (empty($acl[$cat_id]))
    {
      continue;
    }
    foreach ($acl[$cat_id] as $subject => $role)
    {
      if (!isset($inherited[$subject]) or $role >= $inherited[$subject]['role'])
      {
        $inherited[$subject] = array('role' => (int)$role, 'source' => (int)$cat_id);
      }
    }
  }
  return $inherited;
}

/**
 * Role a new entry starts with: "contribute", or the next role above the
 * inherited one. Null if the subject already inherits "owner" and an entry
 * here would change nothing.
 *
 * @param int $inherited
 * @return int|null
 */
function community_plus_default_new_role($inherited)
{
  if ($inherited >= COMMUNITY_PLUS_ROLE_OWNER)
  {
    return null;
  }
  return max(COMMUNITY_PLUS_ROLE_CONTRIBUTE, $inherited + 1);
}

/**
 * Roles that can be chosen for an entry: those above the inherited role,
 * and the current one. Lower roles would have no effect (no denials).
 *
 * @param int $current
 * @param int $inherited
 * @return int[]
 */
function community_plus_selectable_roles($current, $inherited)
{
  $roles = array();
  for ($role = COMMUNITY_PLUS_ROLE_CONTRIBUTE; $role <= COMMUNITY_PLUS_ROLE_OWNER; $role++)
  {
    if ($role > $inherited or $role == $current)
    {
      $roles[] = $role;
    }
  }
  return $roles;
}

/**
 * Protection rule (KONZEPT.md 5.1): nobody can lower or remove the last
 * owner entry through which he himself is owner. Admins are exempt.
 *
 * @param int $entry_cat album of the entry to change
 * @param string $entry_subject subject of the entry to change
 * @param int $new_role 0 for removal
 * @param int[] $chain chain of the album the dialog is about
 * @param array $acl
 * @param string[] $user_subjects subjects of the acting user
 * @param bool $is_admin
 * @return bool true if the change is refused
 */
function community_plus_change_protected($entry_cat, $entry_subject, $new_role, $chain, $acl, $user_subjects, $is_admin)
{
  if ($is_admin or $new_role >= COMMUNITY_PLUS_ROLE_OWNER)
  {
    return false;
  }

  $owner_paths = array();
  foreach ($chain as $cat_id)
  {
    foreach ($user_subjects as $subject)
    {
      if (isset($acl[$cat_id][$subject]) and $acl[$cat_id][$subject] >= COMMUNITY_PLUS_ROLE_OWNER)
      {
        $owner_paths[] = $cat_id.'|'.$subject;
      }
    }
  }

  return array($entry_cat.'|'.$entry_subject) == $owner_paths;
}

/**
 * Whether a user or a group sees an album, by the rules of the core
 * (calculate_permissions): every album of the chain must be visible, and
 * every private one must be granted to the subject.
 *
 * @param array $chain_infos one per album, top first: 'id', 'status' ('public'|'private'), 'visible' (bool)
 * @param int[] $granted ids of the private albums granted to the subject (user and his groups)
 * @param bool $is_admin admins see locked albums, but private ones only with a grant
 * @return bool
 */
function community_plus_sees_album($chain_infos, $granted, $is_admin=false)
{
  $granted = array_flip(array_map('intval', $granted));
  foreach ($chain_infos as $info)
  {
    if (!$info['visible'] and !$is_admin)
    {
      return false;
    }
    if ('private' == $info['status'] and !isset($granted[(int)$info['id']]))
    {
      return false;
    }
  }
  return true;
}

/**
 * Members are the users who get a home album by the settings (KONZEPT.md
 * 5.3, 7.1), whether it exists yet or not. Without home albums, all
 * registered users are members.
 *
 * @param string $status user status
 * @param int[] $group_ids groups of the user
 * @param array $conf normalized plugin configuration
 * @return bool
 */
function community_plus_is_member($status, $group_ids, $conf)
{
  if (!in_array($status, array('normal', 'admin', 'webmaster')))
  {
    return false;
  }
  if ($conf['home_albums'] and 'groups' == $conf['home_for'])
  {
    return count(array_intersect(array_map('intval', $group_ids), $conf['home_groups'])) > 0;
  }
  return true;
}

/**
 * Configuration with all keys, valid values and defaults.
 *
 * @param mixed $stored
 * @return array
 */
function community_plus_normalize_conf($stored)
{
  $stored = is_array($stored) ? $stored : array();

  $conf = array(
    'home_albums' => !empty($stored['home_albums']),
    'home_parent' => isset($stored['home_parent']) ? max(0, (int)$stored['home_parent']) : 0,
    'home_for' => (isset($stored['home_for']) and 'groups' === $stored['home_for']) ? 'groups' : 'all',
    'home_groups' => array(),
    'trash_days' => 28,
    // members see who belongs to a group, in "Rights" and "View rights" (question 17)
    'group_members_visible' => !empty($stored['group_members_visible']),
    'imported_on' => (isset($stored['imported_on']) and is_string($stored['imported_on'])) ? $stored['imported_on'] : '',
    );

  if (isset($stored['home_groups']) and is_array($stored['home_groups']))
  {
    $groups = array_filter(array_map('intval', $stored['home_groups']), function ($id) { return $id > 0; });
    $conf['home_groups'] = array_values(array_unique($groups));
  }
  if (isset($stored['trash_days']) and is_numeric($stored['trash_days']))
  {
    $conf['trash_days'] = min(365, max(1, (int)$stored['trash_days']));
  }

  return $conf;
}

/**
 * Plan of the takeover from Community (KONZEPT.md 12.11). Pure: the caller
 * reads the Community data and the existing entries, and writes the result.
 *
 * Permission rows: 'id', 'type' (any_visitor|any_registered_user|user|group),
 * 'subject_id', 'category_id' (null for the whole gallery), 'cat_exists',
 * 'recursive', 'create_subcategories', 'moderated', 'limited' (bool:
 * nb_photos or storage set), 'user_album' (bool).
 *
 * User albums: 'user_id', 'cat_id'.
 *
 * @param array $permissions
 * @param array $user_albums
 * @param array $community_conf 'user_albums' (bool), 'user_albums_parent' (int)
 * @param array $acl existing entries, cat_id => (subject_key => role)
 * @param int[] $home_users users who already have a home album
 * @return array 'rows' (per Community entry: 'kind', 'ref', 'status', 'notes'),
 *   'acl' (list of array(cat_id, subject_key, role) to write),
 *   'home' (list of array(user_id, cat_id) to write),
 *   'settings' (array for the home album settings, or null)
 */
function community_plus_import_plan($permissions, $user_albums, $community_conf, $acl, $home_users)
{
  $plan = array('rows' => array(), 'acl' => array(), 'home' => array(), 'settings' => null);
  $home_users = array_flip(array_map('intval', $home_users));

  // user albums become home albums, with an owner entry
  foreach ($user_albums as $album)
  {
    $user_key = community_plus_subject_key('user', $album['user_id']);
    // "&&", not "and": the assignment would bind first
    $done = isset($home_users[(int)$album['user_id']])
      && isset($acl[$album['cat_id']][$user_key])
      && $acl[$album['cat_id']][$user_key] >= COMMUNITY_PLUS_ROLE_OWNER;

    $plan['rows'][] = array(
      'kind' => 'user_album',
      'ref' => $album,
      'status' => $done ? 'done' : 'ok',
      'notes' => array(),
      );
    if (!$done)
    {
      if (!isset($home_users[(int)$album['user_id']]))
      {
        $plan['home'][] = array((int)$album['user_id'], (int)$album['cat_id']);
      }
      $plan['acl'][] = array((int)$album['cat_id'], $user_key, COMMUNITY_PLUS_ROLE_OWNER);
    }
  }

  // Who gets user albums becomes the home album setting. Community gives a
  // user album to everybody with any permission except guests, if user
  // albums are switched on (Community include/functions_community.inc.php:161).
  if (!empty($community_conf['user_albums']))
  {
    $all = false;
    $home_groups = array();
    $single_users = false;
    foreach ($permissions as $perm)
    {
      if ('any_registered_user' == $perm['type']) { $all = true; }
      elseif ('group' == $perm['type']) { $home_groups[] = (int)$perm['subject_id']; }
      elseif ('user' == $perm['type']) { $single_users = true; }
    }
    $home_groups = array_values(array_unique($home_groups));

    $row = array('kind' => 'home_rule', 'ref' => array('all' => $all, 'groups' => $home_groups), 'status' => 'ok', 'notes' => array());
    if ($all or !empty($home_groups))
    {
      $plan['settings'] = array(
        'home_albums' => true,
        'home_parent' => max(0, (int)$community_conf['user_albums_parent']),
        'home_for' => $all ? 'all' : 'groups',
        'home_groups' => $all ? array() : $home_groups,
        );
      if ($single_users and !$all)
      {
        $row['status'] = 'simplified';
        $row['notes'][] = 'single_user_home';
      }
    }
    else
    {
      $row['status'] = 'skipped';
      $row['notes'][] = 'single_user_home';
    }
    $plan['rows'][] = $row;
  }

  // upload permissions become "contribute"
  foreach ($permissions as $perm)
  {
    // upload into the own user album: the owner entry of the home album covers it
    if ($perm['user_album'])
    {
      $plan['rows'][] = array('kind' => 'user_album_permission', 'ref' => $perm, 'status' => 'ok', 'notes' => array());
      continue;
    }
    $row = array('kind' => 'permission', 'ref' => $perm, 'status' => 'ok', 'notes' => array());

    if ('any_visitor' == $perm['type'])
    {
      $row['status'] = 'skipped';
      $row['notes'][] = 'guests';
    }
    elseif (null === $perm['category_id'])
    {
      $row['status'] = 'skipped';
      $row['notes'][] = 'whole_gallery';
    }
    elseif (!$perm['cat_exists'])
    {
      $row['status'] = 'skipped';
      $row['notes'][] = 'missing_album';
    }
    else
    {
      $subject = 'any_registered_user' == $perm['type']
        ? COMMUNITY_PLUS_SUBJECT_ALL
        : community_plus_subject_key($perm['type'], $perm['subject_id']);
      $cat_id = (int)$perm['category_id'];

      if (!$perm['recursive'])
      {
        $row['status'] = 'extended';
        $row['notes'][] = 'not_recursive';
      }
      if (!$perm['create_subcategories'])
      {
        $row['status'] = 'extended';
        $row['notes'][] = 'no_subalbums';
      }
      if ($perm['moderated'] or $perm['limited'])
      {
        if ('ok' == $row['status'])
        {
          $row['status'] = 'simplified';
        }
        $row['notes'][] = $perm['moderated'] ? 'moderation' : 'limits';
        if ($perm['moderated'] and $perm['limited'])
        {
          $row['notes'][] = 'limits';
        }
      }

      $existing = isset($acl[$cat_id][$subject]) ? $acl[$cat_id][$subject] : 0;
      if ($existing >= COMMUNITY_PLUS_ROLE_CONTRIBUTE)
      {
        $row['status'] = 'done';
        $row['notes'] = array();
      }
      else
      {
        $plan['acl'][] = array($cat_id, $subject, COMMUNITY_PLUS_ROLE_CONTRIBUTE);
        $acl[$cat_id][$subject] = COMMUNITY_PLUS_ROLE_CONTRIBUTE;
      }
    }
    $plan['rows'][] = $row;
  }

  return $plan;
}

/**
 * What to do about the home album of a user at a page view (KONZEPT.md 7.1).
 * While Community is still active, it creates its own user albums; Community
 * Plus then takes those over instead of creating a second album.
 *
 * @param array $conf normalized plugin configuration
 * @param bool $is_member
 * @param bool $has_row the user has a row in the home album table
 * @param bool $album_exists the album of that row exists
 * @param bool $parent_exists the configured location exists (always true for the top level)
 * @param bool $community_album Community has a user album for this user
 * @param bool $community_creates Community is active and creates user albums
 * @return string 'none', 'adopt' (take over the album of Community), 'wait'
 *   (Community will create it), 'create', or 'recreate' (row points to a deleted album)
 */
function community_plus_home_album_action($conf, $is_member, $has_row, $album_exists, $parent_exists, $community_album=false, $community_creates=false)
{
  if ($has_row and $album_exists)
  {
    return 'none';
  }
  if (!$conf['home_albums'] or !$is_member)
  {
    return 'none';
  }
  if ($community_album)
  {
    return 'adopt';
  }
  if ($community_creates)
  {
    return 'wait';
  }
  if (!$parent_exists)
  {
    return 'none';
  }
  return $has_row ? 'recreate' : 'create';
}

/**
 * Empty albums a user may see (KONZEPT.md 11): the core hides every album
 * without photos from non-admins by putting it on the list of forbidden
 * albums. Albums that are forbidden for real (private without grant, locked)
 * stay forbidden. Of the others, those with a role of the user, also
 * inherited, are shown again. The storage album never (7.8).
 *
 * @param int[] $forbidden all forbidden albums of the user
 * @param int[] $really_forbidden albums forbidden by the permissions alone
 * @param array $uppercats cat_id => array of album ids, top first (for the candidates)
 * @param int[] $role_albums albums with an entry for one of the subjects of the user
 * @param int[] $trash the storage album (7.8)
 * @return int[] albums to remove from the forbidden list
 */
function community_plus_visible_empty_albums($forbidden, $really_forbidden, $uppercats, $role_albums, $trash)
{
  $really = array_flip(array_map('intval', $really_forbidden));
  $roles = array_flip(array_map('intval', $role_albums));
  $trash = array_flip(array_map('intval', $trash));

  $visible = array();
  foreach (array_unique(array_map('intval', $forbidden)) as $cat_id)
  {
    if (isset($really[$cat_id]) or isset($trash[$cat_id]) or !isset($uppercats[$cat_id]))
    {
      continue;
    }
    // a forbidden parent hides the album as well
    $blocked = false;
    $has_role = false;
    foreach ($uppercats[$cat_id] as $id)
    {
      if (isset($really[(int)$id]) or isset($trash[(int)$id]))
      {
        $blocked = true;
      }
      if (isset($roles[(int)$id]))
      {
        $has_role = true;
      }
    }
    if ($has_role and !$blocked)
    {
      $visible[] = $cat_id;
    }
  }
  sort($visible);
  return $visible;
}

/**
 * Name of a new album: trimmed, without tags, at most 255 characters.
 *
 * @param string $name
 * @return string empty if nothing is left
 */
function community_plus_clean_album_name($name)
{
  $name = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$name)));
  return community_plus_cut(community_plus_no_quotes($name), 255);
}

/**
 * Text typed by a member, as it is stored: the themes put names and titles
 * into HTML attributes, some without escaping them (e.g. alt="…" of an
 * album tile), others with it; the core trusts that only admins type them.
 * A straight double quote becomes a typographic one, alternately “ and ”:
 * it cannot end an attribute and looks right everywhere, also where the
 * core escapes (an entity there would show as "&quot;").
 *
 * @param string $text
 * @return string
 */
function community_plus_no_quotes($text)
{
  $open = true;
  return preg_replace_callback('/"/', function () use (&$open) {
    $quote = $open ? "\u{201C}" : "\u{201D}";
    $open = !$open;
    return $quote;
  }, (string)$text);
}

/**
 * Text cut to a number of characters.
 *
 * @param string $text
 * @param int $max
 * @return string
 */
function community_plus_cut($text, $max)
{
  if (mb_strlen($text, 'UTF-8') <= $max)
  {
    return $text;
  }
  $text = mb_substr($text, 0, $max, 'UTF-8');
  return rtrim($text);
}

/**
 * Title from an XMP packet (dc:title, the "Title" of Lightroom), which the
 * core does not read (KONZEPT.md 6). Element form with rdf:Alt, or the short
 * attribute form.
 *
 * @param string $xmp the XMP packet or the beginning of a file
 * @return string|null
 */
function community_plus_xmp_title($xmp)
{
  if (!is_string($xmp) or false === strpos($xmp, 'dc:title'))
  {
    return null;
  }
  $title = null;
  if (preg_match('#<dc:title[^>]*>(.*?)</dc:title>#s', $xmp, $m))
  {
    $inner = $m[1];
    if (preg_match('#<rdf:li[^>]*xml:lang=["\']x-default["\'][^>]*>(.*?)</rdf:li>#s', $inner, $li)
      or preg_match('#<rdf:li[^>]*>(.*?)</rdf:li>#s', $inner, $li))
    {
      $title = $li[1];
    }
    else
    {
      $title = $inner;
    }
  }
  elseif (preg_match('#\sdc:title=(["\'])(.*?)\1#s', $xmp, $m))
  {
    $title = $m[2];
  }
  if (null === $title)
  {
    return null;
  }
  $title = trim(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_XML1, 'UTF-8'));
  return '' === $title ? null : $title;
}

/**
 * What to do with an upload whose file is already in the gallery
 * (KONZEPT.md 6, "Doppelte Dateien").
 *
 * @param bool $in_album the photo is already in the target album
 * @param bool $is_own the uploader is its contributor ("Beitrag von")
 * @param int $role role of the uploader at the target album
 * @return string 'already_here', 'add' (add the existing photo to the album) or 'skip'
 */
function community_plus_duplicate_decision($in_album, $is_own, $role)
{
  if ($in_album)
  {
    return 'already_here';
  }
  return community_plus_can($is_own ? 'add_own' : 'add_others', $role) ? 'add' : 'skip';
}

/**
 * Identifier of a chunked upload chosen by the browser.
 *
 * @param string $id
 * @return bool
 */
function community_plus_valid_upload_id($id)
{
  return is_string($id) and 1 === preg_match('/^[a-z0-9]{16,40}$/', $id);
}

/**
 * Whether the content of an uploaded file fits the extension of its name,
 * e.g. no PNG named ".jpg". Piwigo 17 refuses such a file with an error that
 * ends the request; Community Plus refuses it before, with a reason, on
 * Piwigo 16 too. Like the core, an extension without known types passes.
 *
 * @param string $name file name
 * @param string|false $mime type of the content (finfo)
 * @param array|null $types extension => types, $conf['mime_types_for_ext']
 *   of Piwigo 17; null for the same list for pictures as Piwigo 17
 * @return bool
 */
function community_plus_extension_fits($name, $mime, $types=null)
{
  if (!is_array($types))
  {
    $types = array(
      'jpg' => array('image/jpeg'),
      'jpeg' => array('image/jpeg'),
      'png' => array('image/png'),
      'gif' => array('image/gif'),
      'webp' => array('image/webp'),
      'tif' => array('image/tiff'),
      'tiff' => array('image/tiff'),
      'heic' => array('image/heic', 'image/heif'),
      );
  }
  $dot = strrpos((string)$name, '.');
  $ext = false === $dot ? '' : strtolower(substr($name, $dot + 1));
  if (!isset($types[$ext]))
  {
    return true;
  }
  return in_array($mime, (array)$types[$ext], true);
}

/**
 * What a member may do with a photo (KONZEPT.md 5.2, 7.3, 7.4):
 * - "remove" from the current album and "move" out of it need "delete"
 *   there: own contributions with "contribute", others with "manage";
 * - "delete" (from all albums into the trash) only own contributions,
 *   admins every photo, also outside an album;
 * - "transfer" for the contributor and admins (5.3).
 *
 * @param bool $is_own the member is the contributor ("Beitrag von")
 * @param int $role role at the current album (0 outside an album)
 * @param bool $is_admin
 * @param bool $in_album the page shows an album and the photo lies in it
 * @return array 'remove', 'move', 'delete', 'transfer' (bool each)
 */
function community_plus_photo_actions($is_own, $role, $is_admin, $in_album)
{
  // "&&", not "and": the assignment would bind first
  $remove = ($in_album && community_plus_can($is_own ? 'delete_own' : 'delete_others', $role));
  return array(
    'remove' => (bool)$remove,
    'move' => (bool)$remove,
    'delete' => ($is_own or $is_admin),
    'transfer' => ($is_own or $is_admin),
    );
}

/**
 * Whether a photo may be added to an album (KONZEPT.md 5.4): own
 * contributions with "contribute" at the target, others with "manage".
 *
 * @param bool $is_own
 * @param int $role role at the target album
 * @return bool
 */
function community_plus_can_add_to($is_own, $role)
{
  return community_plus_can($is_own ? 'add_own' : 'add_others', $role);
}

/**
 * Albums "Delete" takes a photo out of (KONZEPT.md 7.4): those the user sees
 * and has at least "contribute" in; admins all albums, also private ones
 * without access. Never the storage album, never the physical album of a
 * synchronised photo (the core cannot break that link).
 *
 * @param int[] $photo_albums albums of the photo
 * @param array $roles cat_id => role of the user (only albums he sees)
 * @param bool $is_admin
 * @param int $storage storage album (7.8), 0 if none
 * @param int $physical storage_category_id of the photo, 0 if none
 * @return array 'scope' (int[]: taken out), 'stay' (int[]: copies that stay)
 */
function community_plus_delete_scope($photo_albums, $roles, $is_admin, $storage, $physical)
{
  $scope = array();
  $stay = array();
  foreach (array_unique(array_map('intval', $photo_albums)) as $cat_id)
  {
    if ($cat_id == (int)$storage)
    {
      continue;
    }
    $reach = ($is_admin or (isset($roles[$cat_id]) and community_plus_can('delete_own', $roles[$cat_id])));
    if ($reach and $cat_id != (int)$physical)
    {
      $scope[] = $cat_id;
    }
    else
    {
      $stay[] = $cat_id;
    }
  }
  sort($scope);
  sort($stay);
  return array('scope' => $scope, 'stay' => $stay);
}

/**
 * Whether a photo belongs to "Meine Fotos" of a user (KONZEPT.md 7.2): an
 * own contribution that lies in an album he sees and has at least
 * "contribute" in, or in no album and in no trash.
 *
 * @param bool $is_own
 * @param int[] $photo_albums albums of the photo without the storage album
 * @param array $roles cat_id => role of the user (only albums he sees)
 * @param bool $in_trash the photo is in any trash
 * @return bool
 */
function community_plus_in_my_photos($is_own, $photo_albums, $roles, $in_trash)
{
  if (!$is_own)
  {
    return false;
  }
  if (empty($photo_albums))
  {
    return !$in_trash;
  }
  foreach ($photo_albums as $cat_id)
  {
    if (isset($roles[(int)$cat_id]) and community_plus_can('add_own', $roles[(int)$cat_id]))
    {
      return true;
    }
  }
  return false;
}

/**
 * Whether a photo hangs at the storage album (KONZEPT.md 7.8): exactly when
 * it lies in no other album, whether it is in a trash or not.
 *
 * @param int[] $photo_albums albums of the photo without the storage album
 * @return bool
 */
function community_plus_needs_storage($photo_albums)
{
  return empty($photo_albums);
}

/**
 * Where "Restore" puts a photo back (KONZEPT.md 7.5): into every remembered
 * album that still exists and in which the user still has a role.
 *
 * @param int[] $remembered albums of the trash entry
 * @param int[] $existing albums that still exist
 * @param array $roles cat_id => role of the user
 * @return array 'back' (int[]), 'gone' (int[]: album deleted), 'norole' (int[])
 */
function community_plus_restore_targets($remembered, $existing, $roles)
{
  $existing = array_flip(array_map('intval', $existing));
  $out = array('back' => array(), 'gone' => array(), 'norole' => array());
  foreach (array_unique(array_map('intval', $remembered)) as $cat_id)
  {
    if (!isset($existing[$cat_id]))
    {
      $out['gone'][] = $cat_id;
    }
    elseif (!isset($roles[$cat_id]) or !community_plus_can('add_own', $roles[$cat_id]))
    {
      $out['norole'][] = $cat_id;
    }
    else
    {
      $out['back'][] = $cat_id;
    }
  }
  return $out;
}

/**
 * Days a photo still stays in the trash (KONZEPT.md 7.5).
 *
 * @param int $deleted_on timestamp of the deletion
 * @param int $now timestamp
 * @param int $days period of the settings
 * @return int 0 means: due today
 */
function community_plus_trash_days_left($deleted_on, $now, $days)
{
  $passed = (int)floor(($now - $deleted_on) / 86400);
  return max(0, $days - $passed);
}

/**
 * Whether a user sees a photo: it lies in at least one album he may open,
 * and its privacy level is not above his (like the core).
 *
 * @param int[] $photo_albums albums of the photo
 * @param int[] $forbidden albums forbidden for the user
 * @param int $photo_level
 * @param int $user_level
 * @return bool
 */
function community_plus_sees_photo($photo_albums, $forbidden, $photo_level, $user_level)
{
  if ((int)$photo_level > (int)$user_level)
  {
    return false;
  }
  return count(array_diff(array_map('intval', $photo_albums), array_map('intval', $forbidden))) > 0;
}

/**
 * List of the last target albums (KONZEPT.md 12.4): the new one first, no
 * repetitions, at most $max entries.
 *
 * @param int[] $recent
 * @param int $cat_id
 * @param int $max
 * @return int[]
 */
function community_plus_push_recent($recent, $cat_id, $max=5)
{
  $list = array((int)$cat_id);
  foreach ((array)$recent as $id)
  {
    if ((int)$id != (int)$cat_id and (int)$id > 0)
    {
      $list[] = (int)$id;
    }
  }
  return array_slice($list, 0, $max);
}

/**
 * What a member may change in the side panel of the photo page (KONZEPT.md
 * 5.4, 12.6):
 * - "caption" (title and description) of the photo in the current album:
 *   own contributions with "contribute" there, others with "edit";
 * - "photo" (author and tags, valid everywhere): the same rights in an
 *   album the photo is placed in (uploaded, moved, or there before Community
 *   Plus), not one it was only added to; from any album. A photo placed
 *   in no album (only added ones are left): its contributor (decided
 *   2026-12-03);
 * - admins everything. The date of capture never (EXIF).
 *
 * @param bool $is_own the member is the contributor
 * @param int $role role at the current album
 * @param int[] $placed_roles roles at the albums the photo is placed in,
 *    empty when it is placed in none
 * @param bool $is_admin
 * @return array 'caption', 'photo' (bool each)
 */
function community_plus_edit_rights($is_own, $role, $placed_roles, $is_admin)
{
  if ($is_admin)
  {
    return array('caption' => true, 'photo' => true);
  }
  $task = $is_own ? 'edit_own' : 'edit_others';
  $photo = ($is_own and empty($placed_roles));
  foreach ((array)$placed_roles as $placed)
  {
    if (community_plus_can($task, $placed))
    {
      $photo = true;
      break;
    }
  }
  return array('caption' => community_plus_can($task, $role), 'photo' => $photo);
}

/**
 * Title or description typed by a member. The themes show them as HTML,
 * like the core; members keep only bold and italic without attributes, as
 * the core allows them through its web service, admins anything when the
 * gallery allows HTML in descriptions.
 *
 * @param string $text
 * @param bool $allow_html
 * @param int $max maximum length in characters, 0 for none
 * @return string|null null when empty
 */
function community_plus_clean_caption($text, $allow_html, $max=0)
{
  $text = trim(str_replace("\r\n", "\n", (string)$text));
  if (!$allow_html)
  {
    $text = strip_tags($text, '<b><strong><em><i>');
    $text = preg_replace('#<(/?)(b|strong|em|i)\b[^>]*>#i', '<$1$2>', $text);
    // the allowed tags have no attributes: every double quote is text
    $text = community_plus_no_quotes($text);
  }
  if ($max > 0)
  {
    $text = community_plus_cut($text, $max);
  }
  return '' === $text ? null : $text;
}

/**
 * Author typed by a member: plain text on one line.
 *
 * @param string $text
 * @return string|null null when empty
 */
function community_plus_clean_author($text)
{
  $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$text)));
  $text = community_plus_cut(community_plus_no_quotes($text), 255);
  return '' === $text ? null : $text;
}

/**
 * Characters of a permalink as the member types them (KONZEPT.md 8, 12.10):
 * lower case, umlauts to ae/oe/ue, ß to ss, accents dropped, everything the
 * core does not allow becomes "-" (no "/": flat names). js/share.js does the
 * same while typing.
 *
 * @param string $text
 * @return string
 */
function community_plus_permalink_chars($text)
{
  $text = mb_strtolower((string)$text, 'UTF-8');
  $text = strtr($text, array(
    'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'å' => 'a',
    'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ā' => 'a', 'ç' => 'c', 'č' => 'c', 'ć' => 'c',
    'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
    'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ō' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u',
    'ý' => 'y', 'ÿ' => 'y', 'š' => 's', 'ž' => 'z', 'ł' => 'l',
    ));
  $text = preg_replace('/[^a-z0-9_-]+/', '-', $text);
  return preg_replace('/-{2,}/', '-', $text);
}

/**
 * A permalink ready to be saved: the characters of
 * community_plus_permalink_chars(), no "-" at the ends.
 *
 * @param string $text
 * @return string empty when nothing is left
 */
function community_plus_permalink_clean($text)
{
  return trim(community_plus_permalink_chars($text), '-_');
}

/**
 * Whether the core accepts a cleaned permalink: not empty, not numeric, not
 * digits followed by "-" (admin/include/functions_permalinks.php).
 *
 * @param string $permalink
 * @return bool
 */
function community_plus_permalink_valid($permalink)
{
  return '' !== $permalink
    and $permalink === community_plus_permalink_clean($permalink)
    and !preg_match('/^\d+(-.*)?$/', $permalink);
}

/**
 * Suggested permalink from an album name: leading numbers go to the end
 * ("2026 Kalender" → "kalender-2026"); a name of numbers only gets "album-".
 *
 * @param string $name plain text
 * @return string
 */
function community_plus_permalink_from_name($name)
{
  $link = community_plus_permalink_clean($name);
  if (preg_match('/^(\d+(?:[-_]\d+)*)[-_](.+)$/', $link, $m) and !preg_match('/^\d+$/', $m[2]))
  {
    $link = $m[2].'-'.$m[1];
  }
  if ('' === $link)
  {
    return 'album';
  }
  return community_plus_permalink_valid($link) ? $link : 'album-'.$link;
}

/**
 * First free permalink of the candidates: the wanted one, then with the
 * parent appended (KONZEPT.md 8), then with a number.
 *
 * @param string $wanted cleaned and valid
 * @param string $parent permalink part of the parent album, '' for none
 * @param callable $taken function (string) → bool
 * @return string
 */
function community_plus_permalink_free($wanted, $parent, $taken)
{
  if (!$taken($wanted))
  {
    return $wanted;
  }
  $base = $wanted;
  if ('' !== $parent and $parent !== $wanted and substr($wanted, -strlen($parent) - 1) !== '-'.$parent)
  {
    $base = $wanted.'-'.$parent;
    if (!$taken($base))
    {
      return $base;
    }
  }
  for ($i = 2; ; $i++)
  {
    if (!$taken($base.'-'.$i))
    {
      return $base.'-'.$i;
    }
  }
}

/**
 * Orders of the photos a member can choose for an album (KONZEPT.md 12.12),
 * as the core stores them in categories.image_order.
 *
 * @return string[] key => SQL order
 */
function community_plus_album_orders()
{
  return array(
    // quoted as the core does: MySQL 8 reserves the word rank
    'manual' => '`rank` ASC',
    'date_asc' => 'date_creation ASC',
    'date_desc' => 'date_creation DESC',
    'title' => 'name ASC',
    'added' => 'date_available DESC',
    );
}

/**
 * Key of the order of an album: one of community_plus_album_orders(),
 * 'default' for the order of the gallery, 'other' for one an admin chose.
 *
 * @param string|null $image_order
 * @return string
 */
function community_plus_album_order_key($image_order)
{
  // with or without the quotes around rank (core and older versions)
  $image_order = trim(preg_replace('/\s+/', ' ', str_replace('`', '', (string)$image_order)));
  if ('' === $image_order)
  {
    return 'default';
  }
  $orders = array_map(function ($o) { return strtolower(str_replace('`', '', $o)); }, community_plus_album_orders());
  $key = array_search(strtolower($image_order), $orders);
  return false === $key ? 'other' : $key;
}

/**
 * Manual order of an album after "Arrange" (KONZEPT.md 12.12): the photos
 * in the order sent, then those the member does not see, in their order.
 * Photos not in the album are ignored.
 *
 * @param int[] $wanted new order of the photos the member sees
 * @param int[] $all all photos of the album in their current order
 * @return int[]
 */
function community_plus_rank_order($wanted, $all)
{
  $in = array_flip($all);
  $order = array();
  foreach ($wanted as $id)
  {
    if (isset($in[$id]) and !isset($order[$id]))
    {
      $order[$id] = $id;
    }
  }
  foreach ($all as $id)
  {
    if (!isset($order[$id]))
    {
      $order[$id] = $id;
    }
  }
  return array_values($order);
}

/**
 * How the inherited roles of an album change when it moves (KONZEPT.md
 * 12.12: the question before moving names them).
 *
 * @param array $old community_plus_inherited_entries() at the old place
 * @param array $new the same at the new place
 * @return array subject_key => array('from' => int, 'to' => int), 0 for none;
 *    "all" first, then groups, then members
 */
function community_plus_inherit_changes($old, $new)
{
  $changes = array();
  foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key)
  {
    $from = isset($old[$key]) ? (int)$old[$key]['role'] : 0;
    $to = isset($new[$key]) ? (int)$new[$key]['role'] : 0;
    if ($from != $to)
    {
      $changes[$key] = array('from' => $from, 'to' => $to);
    }
  }
  uksort($changes, function ($a, $b) {
    $rank = function ($k) { return COMMUNITY_PLUS_SUBJECT_ALL === $k ? 0 : ('g' === $k[0] ? 1 : 2); };
    return $rank($a) == $rank($b) ? strnatcmp($a, $b) : $rank($a) - $rank($b);
  });
  return $changes;
}

/**
 * Where an album may move to (KONZEPT.md 12.12): not into itself or below
 * itself, not where it is; to the top level only for admins.
 *
 * @param int $cat_id
 * @param int[] $album_chain album ids from the top down to the album
 * @param int $parent_id new parent, 0 for the top level
 * @param int[] $parent_chain album ids from the top down to the new parent
 * @param bool $is_admin
 * @return bool
 */
function community_plus_valid_album_target($cat_id, $album_chain, $parent_id, $parent_chain, $is_admin)
{
  $current = count($album_chain) > 1 ? (int)$album_chain[count($album_chain) - 2] : 0;
  if ($parent_id == $current)
  {
    return false;
  }
  if (0 == $parent_id)
  {
    return $is_admin;
  }
  return !in_array((int)$cat_id, array_map('intval', $parent_chain));
}

/**
 * Data for a script block of the page: like json_encode(), but "<", ">",
 * "&" and quotes are escaped, so that no text can end the <script> block.
 *
 * @param mixed $value
 * @return string
 */
function community_plus_js($value)
{
  return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}
