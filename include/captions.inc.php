<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Caption in the album (milestone 4b, KONZEPT.md 5.4, NOTES.md P7): in an
 * album a photo was added to, the theme shows title and description of that
 * album instead of the core caption. Without an album (search, tags, most
 * recent photos ...) the core caption stays.
 */

include_once(COMMUNITY_PLUS_PATH . 'include/actions.inc.php');

/**
 * Album of the page, if the page shows the photos of one album.
 *
 * @return int 0 without an album
 */
function community_plus_caption_album()
{
  global $page;
  if (isset($page['section']) and 'categories' == $page['section'] and isset($page['category']['id']))
  {
    return (int)$page['category']['id'];
  }
  return 0;
}

/**
 * Own captions in the album of the page, read once per page and photo.
 *
 * @param int[] $ids
 * @return array image_id => ('name', 'comment')
 */
function community_plus_page_captions($ids)
{
  static $known = array(), $album = null;

  $cat_id = community_plus_caption_album();
  if (!$cat_id)
  {
    return array();
  }
  if ($album !== $cat_id)
  {
    $album = $cat_id;
    $known = array();
  }
  $ids = array_map('intval', (array)$ids);
  $missing = array_diff($ids, array_keys($known));
  if (!empty($missing))
  {
    $known += array_fill_keys($missing, null);
    foreach (community_plus_added_captions($missing, $cat_id) as $id => $caption)
    {
      $known[(int)$id] = $caption;
    }
  }
  $captions = array();
  foreach ($ids as $id)
  {
    if (isset($known[$id]))
    {
      $captions[$id] = $known[$id];
    }
  }
  return $captions;
}

/**
 * A row of the photo table with the caption of the album.
 *
 * @param array $row
 * @param array $caption ('name', 'comment')
 * @return array
 */
function community_plus_with_caption($row, $caption)
{
  $row['name'] = $caption['name'];
  $row['comment'] = $caption['comment'];
  return $row;
}

/**
 * Event handler (loc_end_index_thumbnails, before RV Thumb Scroller): the
 * thumbnails of the album page, also those loaded while scrolling.
 *
 * @param array $tpl_vars
 * @param array $pictures rows of the photo table
 * @return array
 */
function community_plus_caption_thumbnails($tpl_vars, $pictures)
{
  if (empty($tpl_vars))
  {
    return $tpl_vars;
  }
  $captions = community_plus_page_captions(array_column($tpl_vars, 'id'));
  if (empty($captions))
  {
    return $tpl_vars;
  }
  foreach ($tpl_vars as $i => $var)
  {
    $id = (int)$var['id'];
    if (!isset($captions[$id]))
    {
      continue;
    }
    $row = community_plus_with_caption($var, $captions[$id]);
    $name = render_element_name($row);
    $desc = render_element_description($row, 'main_page_element_description');
    $tpl_vars[$i] = array_merge($row, array(
      'NAME' => $name,
      'TN_ALT' => htmlspecialchars(strip_tags($name)),
      'TN_TITLE' => get_thumbnail_title($row, $name, $desc),
      'DESCRIPTION' => $desc,
      ));
  }
  return $tpl_vars;
}

/**
 * Event handler (picture_pictures_data): title and description of the photo
 * page, of the photos before and after it, and the title in the browser tab.
 *
 * @param array $picture 'current', 'previous', 'next', 'first', 'last'
 * @return array
 */
function community_plus_caption_picture($picture)
{
  global $title;

  $ids = array();
  foreach ($picture as $entry)
  {
    if (is_array($entry) and isset($entry['id']))
    {
      $ids[] = (int)$entry['id'];
    }
  }
  $captions = community_plus_page_captions($ids);
  if (empty($captions))
  {
    return $picture;
  }
  foreach ($picture as $key => $entry)
  {
    if (!is_array($entry) or !isset($entry['id']) or !isset($captions[(int)$entry['id']]))
    {
      continue;
    }
    $entry = community_plus_with_caption($entry, $captions[(int)$entry['id']]);
    $entry['TITLE'] = render_element_name($entry);
    $entry['TITLE_ESC'] = str_replace('"', '&quot;', $entry['TITLE']);
    $picture[$key] = $entry;
  }
  // the core took the title of the browser tab before this event
  if (isset($picture['current']['TITLE']))
  {
    $title = $picture['current']['TITLE'];
  }
  return $picture;
}

/**
 * Event handler (loc_end_index, loc_end_picture, after the theme): Bootstrap
 * Darkroom builds a list of all photos of the album for its slideshow and
 * filmstrip, from the photo table (NOTES.md P7). Entries still showing the
 * core caption get the caption of the album, written as the theme does.
 */
function community_plus_caption_theme_list()
{
  global $template;

  $list = $template->get_template_vars('thumbnails');
  if (empty($list) or !is_array($list))
  {
    return;
  }
  $captions = community_plus_page_captions(array_column($list, 'id'));
  if (empty($captions))
  {
    return;
  }
  $changed = false;
  foreach ($list as $i => $var)
  {
    $id = isset($var['id']) ? (int)$var['id'] : 0;
    if (!isset($captions[$id])
      or ((string)$var['name'] === (string)$captions[$id]['name'] and (string)$var['comment'] === (string)$captions[$id]['comment']))
    {
      continue;
    }
    $row = community_plus_with_caption($var, $captions[$id]);
    $name = render_element_name($row);
    $desc = render_element_description($row, 'main_page_element_description');
    $list[$i] = array_merge($row, array(
      'NAME' => $name,
      'TN_ALT' => htmlspecialchars(strip_tags($name)),
      'DESCRIPTION' => htmlspecialchars(strip_tags($desc)),
      ));
    $changed = true;
  }
  if ($changed)
  {
    $template->assign('thumbnails', $list);
  }
}
