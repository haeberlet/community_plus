<?php
defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

/**
 * Inline SVG icons of the gallery (no icon font, KONZEPT.md / CLAUDE.md).
 *
 * @param string $name
 * @return string
 */
function community_plus_icon($name)
{
  $paths = array(
    'rights' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6.5 6.5 0 0 1 3.5 6"/>',
    );
  return '<svg class="community-plus-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    .$paths[$name].'</svg>';
}

/**
 * Event handler: buttons of Community Plus in the toolbar of an album page.
 * M1 has only "Rights", for owners of the album and admins (KONZEPT.md 12.8).
 */
function community_plus_index_buttons()
{
  global $page, $template;

  if (!isset($page['section']) or 'categories' != $page['section'] or empty($page['category']['id']))
  {
    return;
  }
  $cat_id = (int)$page['category']['id'];
  if (in_array($cat_id, community_plus_trash_albums()))
  {
    return;
  }
  if (!community_plus_can('manage_rights', community_plus_current_role($cat_id)))
  {
    return;
  }

  $label = l10n('Rights');
  $template->add_index_button(
    '<a href="#" id="communityPlusRightsButton" class="nav-link pwg-state-default pwg-button" title="'.htmlspecialchars($label).'" rel="nofollow">'
      .community_plus_icon('rights')
      .'<span class="pwg-button-text d-lg-none ml-2">'.$label.'</span></a>',
    BUTTONS_RANK_NEUTRAL
    );

  $template->func_combine_css(array(
    'id' => 'community_plus_rights',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/css/rights.css',
    ));
  $template->func_combine_script(array(
    'id' => 'community_plus_rights',
    'load' => 'footer',
    'path' => 'plugins/'.COMMUNITY_PLUS_ID.'/js/rights.js',
    ));

  $config = array(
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

  $template->block_footer_script(null, 'window.communityPlusRights = '.json_encode($config).';');
}
