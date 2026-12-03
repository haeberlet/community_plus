<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/*
 * Photo page (milestone 4b, KONZEPT.md 12.6): share, pencil, add, move,
 * "Remove from album" and delete in the toolbar of the theme, from "contribute" at the current
 * album on; the pencil opens the side panel (js/photo.js). One pencil for
 * all: the admin pencil of the core goes, admins reach the admin area from
 * the side panel.
 */

include_once(COMMUNITY_PLUS_PATH . 'include/toolbar.inc.php');

/**
 * Event handler (loc_end_picture).
 */
function community_plus_picture_tools()
{
  global $page, $picture, $template, $user, $conf;

  if (!isset($page['image_id']) or 'deleted_photos' == $page['section'])
  {
    return;
  }
  $cat_id = ('categories' == $page['section'] and !empty($page['category']['id'])) ? (int)$page['category']['id'] : 0;
  $image_id = (int)$page['image_id'];
  if ($cat_id == community_plus_storage_album())
  {
    return;
  }
  // a photo of a sub-album shown in a flat list does not lie in this album
  if ($cat_id and !count(query2array('SELECT 1 FROM '.IMAGE_CATEGORY_TABLE.' WHERE image_id = '.$image_id.' AND category_id = '.$cat_id.';')))
  {
    $cat_id = 0;
  }
  $role = $cat_id ? community_plus_current_role($cat_id) : 0;

  // the link to the photo in this album, also for guests (12.10)
  if ($cat_id)
  {
    community_plus_share_button($page['category'], $role, array('id' => $image_id, 'file' => $picture['current']['file']));
  }
  if (is_a_guest() or 'generic' == $user['status'])
  {
    return;
  }
  $photos = community_plus_visible_photos(array($image_id));
  if (!isset($photos[$image_id]))
  {
    return;
  }
  $photo = $photos[$image_id];
  $own = ($photo['added_by'] == $user['id']);
  // pencil, move, remove and delete from "contribute" in the album (12.6)
  $tools = ($cat_id and community_plus_can('edit_own', $role));

  $texts = community_plus_selection_texts();
  $can_remove = $can_delete = false;
  if ($tools)
  {
    // one pencil for all (12.6)
    $template->clear_assign('U_PHOTO_ADMIN');

    $actions = community_plus_photo_actions($own, $role, is_admin(), true);
    $can_remove = ($actions['remove'] and (int)$photo['storage_category_id'] != $cat_id);
    // deleting reaches own photos only in albums with a role (7.4)
    $can_delete = (is_admin() || ($own && count(community_plus_delete_reach(array($image_id), false)) > 0));
    $remove_why = $texts['partialWhy1']['remove'];
    $delete_why = ($actions['remove'] and !$own) ? $texts['partialWhy1']['deleteRemove'] : $texts['partialWhy1']['delete'];

    $template->add_picture_button(community_plus_toolbar_button('communityPlusEditButton', 'edit', l10n('Edit (photo)')), BUTTONS_RANK_NEUTRAL);
  }
  // add to an album wherever a member sees the photo, as in the selection mode (12.3)
  $template->add_picture_button(community_plus_toolbar_button('communityPlusAddButton', 'add', l10n('Add to album')), BUTTONS_RANK_NEUTRAL);
  if ($tools)
  {
    $template->add_picture_button(community_plus_picture_button('communityPlusMoveButton', 'move', l10n('Move to album'), $can_remove ? '' : $texts['partialWhy1']['remove']), BUTTONS_RANK_NEUTRAL);
    $template->add_picture_button(community_plus_picture_button('communityPlusRemoveButton', 'remove', l10n('Remove from album'), $can_remove ? '' : $remove_why), BUTTONS_RANK_NEUTRAL);
    $template->add_picture_button(community_plus_picture_button('communityPlusDeleteButton', 'delete', l10n('Delete'), $can_delete ? '' : $delete_why), BUTTONS_RANK_NEUTRAL);
  }

  // after removing or deleting: the next photo, else the one before, else the album
  $next = isset($picture['next']['url']) ? $picture['next']['url'] : (isset($picture['previous']['url']) ? $picture['previous']['url'] : $template->get_template_vars('U_UP'));

  $template->func_combine_css(array(
    'id' => 'community_plus_gallery',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/css/gallery.css',
    ));
  community_plus_album_picker_script();
  $template->func_combine_script(array(
    'id' => 'community_plus_photo',
    'load' => 'footer',
    'require' => 'community_plus_albumpicker',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/photo.js',
    ));
  $icons = array();
  foreach (array('close', 'gear', 'transfer', 'search', 'x', 'chevron', 'emptyalbum') as $name)
  {
    $icons[$name] = community_plus_icon($name);
  }
  $template->block_footer_script(null, 'window.communityPlusPhoto = '.community_plus_js(array(
    'ws' => get_root_url().'ws.php?format=json',
    'token' => get_pwg_token(),
    'imageId' => $image_id,
    'catId' => $cat_id,
    'own' => $own,
    'canRemove' => $can_remove,
    'canDelete' => $can_delete,
    'trashDays' => (int)$conf['community_plus']['trash_days'],
    'next' => $next,
    'self' => $picture['current']['url'],
    'icons' => $icons,
    'text' => array_merge($texts, array(
      'edit' => l10n('Edit (photo)'),
      'title' => l10n('Title'),
      'description' => l10n('Description'),
      'author' => l10n('Author'),
      'date' => l10n('Date of capture'),
      'tags' => l10n('Tags'),
      'addTag' => l10n('Add tag …'),
      'removeTag' => l10n('Remove tag %s'),
      'noTag' => l10n('No matching tag. New tags are created by an admin.'),
      'saved' => l10n('Saved'),
      'notSaved' => l10n('Could not be saved.'),
      'by' => l10n('Contribution by %s'),
      'adminArea' => l10n('Open in the admin area'),
      'lockedCaption' => l10n('You may not change the caption in this album.'),
      'original' => l10n('Original'),
      'originalIn' => l10n('Original in "%s"'),
      'useOriginal' => l10n('Use the original'),
      'lockedPhoto' => l10n('Author and tags can be changed by whoever may edit the photo in an album it was uploaded or moved to.'),
      )),
    )).';');
}

/**
 * A toolbar button that may be locked, with the reason as tooltip.
 *
 * @param string $id
 * @param string $icon
 * @param string $label
 * @param string $locked reason, empty when the button works
 * @return string
 */
function community_plus_picture_button($id, $icon, $label, $locked)
{
  $html = community_plus_toolbar_button($id, $icon, $label);
  if ('' === $locked)
  {
    return $html;
  }
  return str_replace(
    array('class="nav-link pwg-state-default pwg-button community-plus-tb"', 'title="'.htmlspecialchars($label).'"'),
    array('class="nav-link pwg-state-default pwg-button community-plus-tb community-plus-tb-off" aria-disabled="true"', 'title="'.htmlspecialchars($label.' – '.$locked).'"'),
    $html);
}
