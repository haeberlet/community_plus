<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Pages of their own in the theme (milestone 4a, KONZEPT.md 7.2, 7.5, 7.8):
 * "Meine Fotos", "Alle Fotos" (admins) and "Gelöschte Fotos". They are
 * sections of the core like "Favorites": the core builds their addresses
 * (index.php?/my_photos, picture.php?/123/my_photos), the theme shows the
 * photos, the plugin only sets the list of photos. The photo page only
 * checks that the photo is in this list, so photos in no album open as well.
 */

include_once(COMMUNITY_PLUS_PATH . 'include/actions.inc.php');

/**
 * Sections of the plugin.
 *
 * @return string[]
 */
function community_plus_sections()
{
  return array('my_photos', 'all_photos', 'deleted_photos');
}

/**
 * Title of a section.
 *
 * @param string $section
 * @return string
 */
function community_plus_section_name($section)
{
  $names = array(
    'my_photos' => l10n('My photos'),
    'all_photos' => l10n('All photos'),
    'deleted_photos' => l10n('Deleted photos'),
    );
  return $names[$section];
}

/**
 * Event handler (loc_end_section_init): the core does not know the token of
 * the section and treats the page as its home page; the plugin takes over.
 */
function community_plus_section_init()
{
  global $tokens, $page, $user, $conf;

  $script = script_basename();
  if (!in_array($script, array('index', 'picture')) or empty($tokens))
  {
    return;
  }
  $token = isset($tokens['picture' == $script ? 1 : 0]) ? $tokens['picture' == $script ? 1 : 0] : '';
  if (!in_array($token, community_plus_sections()))
  {
    return;
  }

  if (is_a_guest() or 'generic' == $user['status'] or ('all_photos' == $token and !is_admin()))
  {
    access_denied();
  }
  // the trash has its own large view without rating and comments (12.9)
  if ('deleted_photos' == $token and 'picture' == $script)
  {
    redirect(make_index_url(array('section' => 'deleted_photos')));
  }

  $old = $page['section'];
  $page['section'] = $token;
  unset($page['is_homepage'], $page['flat'], $page['category'], $page['combined_categories']);

  if ('my_photos' == $token)
  {
    $page['items'] = community_plus_my_photos($user['id']);
    if (empty($page['items']))
    {
      $page['comment'] = l10n('You have not contributed any photos yet.');
    }
  }
  elseif ('all_photos' == $token)
  {
    $page['items'] = community_plus_all_photos();
  }
  else
  {
    $page['items'] = community_plus_trash_items($user['id']);
    $page['comment'] = empty($page['items']) ? l10n('No deleted photos.')
      : l10n('Deleted photos are deleted for good after %d days.', $conf['community_plus']['trash_days']);
  }

  // the photo page of the core needs at least one album of the photo it may
  // show; a photo in no album only hangs at the storage album. For this one
  // page view the storage album is allowed, only if the photo is in the list
  // of the page, and taken out of the list of albums shown again
  // (community_plus_picture_albums).
  if ('picture' == $script and 'deleted_photos' != $token and !empty($page['image_id'])
    and in_array((int)$page['image_id'], $page['items']))
  {
    global $community_plus_open_storage;
    $storage = community_plus_storage_album();
    if ($storage)
    {
      $forbidden = array_diff(array_map('intval', explode(',', $user['forbidden_categories'])), array($storage));
      $user['forbidden_categories'] = empty($forbidden) ? '0' : implode(',', $forbidden);
      $community_plus_open_storage = $storage;
    }
  }

  $url = make_index_url(array('section' => $token));
  $page['title'] = '<a href="'.$url.'">'.community_plus_section_name($token).'</a>';
  $page['section_title'] = '<a href="'.get_gallery_home_url().'">'.l10n('Home').'</a>'.$conf['level_separator'].$page['title'];
  $page['meta_robots'] = array('noindex' => 1, 'nofollow' => 1);

  $page['body_classes'] = array_values(array_diff($page['body_classes'], array('section-'.$old)));
  $page['body_classes'][] = 'section-'.$token;
  $page['body_data']['section'] = $token;
}

/**
 * Event handler (loc_end_picture): the storage album is not shown in the
 * list of albums of a photo (see community_plus_section_init()).
 */
function community_plus_picture_albums()
{
  global $template, $community_plus_open_storage;

  if (empty($community_plus_open_storage))
  {
    return;
  }
  $list = $template->get_template_vars('related_categories');
  if (empty($list))
  {
    return;
  }
  $pattern = '#/category/'.(int)$community_plus_open_storage.'(?:["\'/-]|$)#';
  $keep = array_values(array_filter($list, function ($html) use ($pattern) { return !preg_match($pattern, $html); }));
  $template->clear_assign('related_categories');
  foreach ($keep as $html)
  {
    $template->append('related_categories', $html);
  }
}

/**
 * Albums the current user sees and has at least "contribute" in.
 *
 * @return array cat_id => role
 */
function community_plus_role_albums()
{
  global $user;

  $forbidden = array_filter(array_map('intval', explode(',', $user['forbidden_categories'])));
  $storage = community_plus_storage_album();
  $hidden = array_merge($forbidden, $storage ? array($storage) : array());
  $query = '
SELECT id
  FROM '.CATEGORIES_TABLE.'
  '.(empty($hidden) ? '' : 'WHERE id NOT IN ('.implode(',', $hidden).')').'
;';
  $roles = array();
  foreach (community_plus_current_roles(query2array($query, null, 'id')) as $cat_id => $role)
  {
    if (community_plus_can('add_own', $role))
    {
      $roles[$cat_id] = $role;
    }
  }
  return $roles;
}

/**
 * Order of the photos in "Meine Fotos" and "Alle Fotos": the most recently
 * added first, or the order chosen with the button of the theme (7.2).
 *
 * @return string
 */
function community_plus_section_order()
{
  $order = 'i.date_available DESC, i.id DESC';
  $chosen = pwg_get_session_var('image_order', 0);
  if ($chosen > 0)
  {
    $orders = get_category_preferred_image_orders();
    if (isset($orders[$chosen]) and $orders[$chosen][2] and '' !== $orders[$chosen][1]
      and preg_match('/^[a-z_]+ (ASC|DESC)$/', $orders[$chosen][1]))
    {
      $order = 'i.'.$orders[$chosen][1].', '.$order;
    }
  }
  return $order;
}

/**
 * "Meine Fotos" of a user (KONZEPT.md 7.2): own contributions in an album he
 * sees and has at least "contribute" in, or in no album and in no trash.
 *
 * @param int $user_id the current user
 * @return int[]
 */
function community_plus_my_photos($user_id)
{
  $storage = (int)community_plus_storage_album();
  $roles = community_plus_role_albums();
  $in_albums = empty($roles) ? '0' : '
      EXISTS (
        SELECT 1 FROM '.IMAGE_CATEGORY_TABLE.' AS ic
        WHERE ic.image_id = i.id AND ic.category_id IN ('.implode(',', array_keys($roles)).'))';
  $query = '
SELECT i.id
  FROM '.IMAGES_TABLE.' AS i
  WHERE i.added_by = '.(int)$user_id.'
    AND ('.$in_albums.'
      OR (
        NOT EXISTS (
          SELECT 1 FROM '.IMAGE_CATEGORY_TABLE.' AS ic
          WHERE ic.image_id = i.id AND ic.category_id <> '.$storage.')
        AND NOT EXISTS (
          SELECT 1 FROM '.COMMUNITY_PLUS_TRASH_TABLE.' AS t
          WHERE t.image_id = i.id)))
  ORDER BY '.community_plus_section_order().'
;';
  return array_map('intval', query2array($query, null, 'id'));
}

/**
 * "Alle Fotos" for admins (KONZEPT.md 7.2): every photo of the gallery, also
 * without album, but not those that lie only in a trash.
 *
 * @return int[]
 */
function community_plus_all_photos()
{
  $storage = (int)community_plus_storage_album();
  $query = '
SELECT i.id
  FROM '.IMAGES_TABLE.' AS i
  WHERE EXISTS (
      SELECT 1 FROM '.IMAGE_CATEGORY_TABLE.' AS ic
      WHERE ic.image_id = i.id AND ic.category_id <> '.$storage.')
    OR NOT EXISTS (
      SELECT 1 FROM '.COMMUNITY_PLUS_TRASH_TABLE.' AS t
      WHERE t.image_id = i.id)
  ORDER BY '.community_plus_section_order().'
;';
  return array_map('intval', query2array($query, null, 'id'));
}

/**
 * Photos in the trash of a user, the most recently deleted first (12.9).
 *
 * @param int $user_id
 * @return int[]
 */
function community_plus_trash_items($user_id)
{
  $query = '
SELECT t.image_id
  FROM '.COMMUNITY_PLUS_TRASH_TABLE.' AS t
    INNER JOIN '.IMAGES_TABLE.' AS i ON i.id = t.image_id
  WHERE t.user_id = '.(int)$user_id.'
  ORDER BY t.deleted_on DESC, t.image_id DESC
;';
  return array_map('intval', query2array($query, null, 'image_id'));
}

/**
 * Event handler (loc_begin_page_tail): entries of the plugin in the name
 * menu of the theme, next to "Logout" and "Profile" (KONZEPT.md 7.1).
 */
function community_plus_name_menu()
{
  global $user, $template;

  if ((defined('IN_ADMIN') and IN_ADMIN) or is_a_guest() or 'generic' == $user['status'])
  {
    return;
  }

  $entries = array();
  $home = community_plus_home_of($user['id']);
  if ($home)
  {
    $albums = community_plus_albums(array($home));
    $entries[] = array(
      'id' => 'home',
      'name' => l10n('My home album'),
      'url' => make_index_url(array('category' => array('id' => $home, 'name' => $albums[$home]['name'], 'permalink' => $albums[$home]['permalink']))),
      );
  }
  $entries[] = array('id' => 'my_photos', 'name' => l10n('My photos'), 'url' => make_index_url(array('section' => 'my_photos')));
  if (is_admin())
  {
    $entries[] = array('id' => 'all_photos', 'name' => l10n('All photos'), 'url' => make_index_url(array('section' => 'all_photos')));
  }
  $count = community_plus_trash_count($user['id']);
  $entries[] = array('id' => 'deleted_photos', 'name' => l10n('Deleted photos'), 'url' => make_index_url(array('section' => 'deleted_photos')), 'count' => $count ? $count : null);

  $template->func_combine_script(array(
    'id' => 'community_plus_menu',
    'load' => 'footer',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/menu.js',
    ));
  $template->func_combine_css(array(
    'id' => 'community_plus_gallery',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/css/gallery.css',
    ));
  $template->block_footer_script(null, 'window.communityPlusMenu = '.community_plus_js(array('entries' => $entries)).';');
}

// +-----------------------------------------------------------------------+
// | Like & Bravo (KONZEPT.md 10)                                          |
// +-----------------------------------------------------------------------+

/**
 * Event handler (like_bravo_feedback_own_photos): a photo the member
 * deleted himself, which lies in his trash and in no album, has no feedback
 * in the bell; it comes back with the photo.
 *
 * @param int[] $photos own photos of the member
 * @param int $owner_id
 * @return int[]
 */
function community_plus_feedback_own_photos($photos, $owner_id)
{
  $storage = (int)community_plus_storage_album();
  $query = '
SELECT t.image_id
  FROM '.COMMUNITY_PLUS_TRASH_TABLE.' AS t
  WHERE t.user_id = '.(int)$owner_id.'
    AND NOT EXISTS (
      SELECT 1 FROM '.IMAGE_CATEGORY_TABLE.' AS ic
      WHERE ic.image_id = t.image_id AND ic.category_id <> '.$storage.')
;';
  $trashed = array_map('intval', query2array($query, null, 'image_id'));
  return empty($trashed) ? $photos : array_values(array_diff(array_map('intval', $photos), $trashed));
}

/**
 * Event handler (like_bravo_feedback_photo_urls): an own photo in no album
 * opens from "Meine Fotos"; the photo page of the core would refuse it.
 *
 * @param array $urls image id => URL of the photo page
 * @return array
 */
function community_plus_feedback_photo_urls($urls)
{
  global $user;

  if (empty($urls) or is_a_guest() or 'generic' == $user['status'])
  {
    return $urls;
  }
  $storage = (int)community_plus_storage_album();
  $query = '
SELECT i.id, i.file
  FROM '.IMAGES_TABLE.' AS i
  WHERE i.id IN ('.implode(',', array_map('intval', array_keys($urls))).')
    AND i.added_by = '.(int)$user['id'].'
    AND NOT EXISTS (
      SELECT 1 FROM '.IMAGE_CATEGORY_TABLE.' AS ic
      WHERE ic.image_id = i.id AND ic.category_id <> '.$storage.')
    AND NOT EXISTS (
      SELECT 1 FROM '.COMMUNITY_PLUS_TRASH_TABLE.' AS t
      WHERE t.image_id = i.id)
;';
  foreach (query2array($query) as $image)
  {
    $urls[(int)$image['id']] = make_picture_url(array('image_id' => $image['id'], 'image_file' => $image['file'], 'section' => 'my_photos'));
  }
  return $urls;
}

/**
 * Event handler (like_bravo_mode_ignored_albums): the storage album does not
 * count for the rating mode of a photo; photos only there, i.e. in no album
 * or in a trash, have no rating (KONZEPT.md 10, decided 2026-12-03).
 *
 * @param int[] $ids
 * @return int[]
 */
function community_plus_mode_ignored_albums($ids)
{
  $storage = (int)community_plus_storage_album();
  if ($storage)
  {
    $ids[] = $storage;
  }
  return $ids;
}

/**
 * Event handler (like_bravo_home_albums): the home albums of members, for
 * the links on their names; Like & Bravo checks that the visitor sees them.
 *
 * @param array $homes user id => album id
 * @param int[] $user_ids
 * @return array
 */
function community_plus_feedback_home_albums($homes, $user_ids)
{
  $user_ids = array_filter(array_map('intval', (array)$user_ids));
  if (empty($user_ids))
  {
    return $homes;
  }
  $query = '
SELECT user_id, home_cat_id
  FROM '.COMMUNITY_PLUS_USER_ALBUM_TABLE.'
  WHERE user_id IN ('.implode(',', $user_ids).')
;';
  foreach (query2array($query) as $row)
  {
    $homes[(int)$row['user_id']] = (int)$row['home_cat_id'];
  }
  return $homes;
}

// +-----------------------------------------------------------------------+
// | Batch manager (KONZEPT.md 7.7)                                        |
// +-----------------------------------------------------------------------+

/**
 * Event handler: prefilter "Photos of deleted users".
 *
 * @param array $prefilters
 * @return array
 */
function community_plus_batch_prefilters($prefilters)
{
  $prefilters[] = array('ID' => 'community_plus_deleted_users', 'NAME' => l10n('Photos of deleted users'));
  return $prefilters;
}

/**
 * Event handler: photos whose "added by" points to an account that no
 * longer exists.
 *
 * @param array $filter_sets
 * @param string $prefilter
 * @return array
 */
function community_plus_batch_perform($filter_sets, $prefilter)
{
  global $conf;

  if ('community_plus_deleted_users' != $prefilter)
  {
    return $filter_sets;
  }
  $query = '
SELECT i.id
  FROM '.IMAGES_TABLE.' AS i
    LEFT JOIN '.USERS_TABLE.' AS u ON u.'.$conf['user_fields']['id'].' = i.added_by
  WHERE u.'.$conf['user_fields']['id'].' IS NULL
;';
  $filter_sets[] = query2array($query, null, 'id');
  return $filter_sets;
}
