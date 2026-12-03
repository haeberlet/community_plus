<?php
defined('COMMUNITY_PLUS_PATH') or die('Hacking attempt!');

include_once(COMMUNITY_PLUS_PATH . 'include/import.inc.php');

// +-----------------------------------------------------------------------+
// | Save settings                                                         |
// +-----------------------------------------------------------------------+

if (isset($_POST['submit']))
{
  check_pwg_token();

  $posted = $conf['community_plus'];
  $posted['home_albums'] = isset($_POST['home_albums']);
  $posted['home_parent'] = isset($_POST['home_parent']) ? (int)$_POST['home_parent'] : 0;
  $posted['home_for'] = (isset($_POST['home_for']) and 'groups' === $_POST['home_for']) ? 'groups' : 'all';
  $posted['home_groups'] = (isset($_POST['home_groups']) and is_array($_POST['home_groups'])) ? $_POST['home_groups'] : array();
  $posted['trash_days'] = isset($_POST['trash_days']) ? $_POST['trash_days'] : 28;
  $posted['group_members_visible'] = isset($_POST['group_members_visible']);

  $conf['community_plus'] = community_plus_normalize_conf($posted);
  conf_update_param('community_plus', $conf['community_plus'], true);

  $template->assign('save_success', l10n('Your configuration settings are saved'));
}

// +-----------------------------------------------------------------------+
// | Takeover from Community                                               |
// +-----------------------------------------------------------------------+

$import = null;
if (community_plus_import_available())
{
  $import = array('step' => 'start');
  $data = community_plus_import_read();
  $import['user_albums'] = count($data['user_albums']);
  $import['permissions'] = count(array_filter($data['permissions'], function ($p) { return !$p['user_album']; }));

  if (isset($_POST['import_run']))
  {
    check_pwg_token();
    $done = community_plus_import_run();
    $import['done'] = $done;
    $import['step'] = 'preview';
  }
  elseif (isset($_POST['import_preview']))
  {
    check_pwg_token();
    $import['step'] = 'preview';
  }

  if ('preview' == $import['step'])
  {
    $import['rows'] = community_plus_import_preview(community_plus_import_current_plan());
  }
  $import['imported_on'] = $conf['community_plus']['imported_on'] ? format_date($conf['community_plus']['imported_on']) : '';
}

// +-----------------------------------------------------------------------+
// | Form                                                                  |
// +-----------------------------------------------------------------------+

// albums for the location of the home albums, with their path
$query = '
SELECT id, name, uppercats, global_rank
  FROM '.CATEGORIES_TABLE.'
  ORDER BY global_rank
;';
$all_albums = query2array($query, 'id');
$album_options = array(0 => l10n('Albums (top level)'));
foreach ($all_albums as $id => $album)
{
  $path = array();
  foreach (explode(',', $album['uppercats']) as $cat_id)
  {
    if (isset($all_albums[$cat_id]))
    {
      $path[] = trigger_change('render_category_name', $all_albums[$cat_id]['name'], 'community_plus_admin');
    }
  }
  $album_options[(int)$id] = strip_tags(implode(' / ', $path));
}

$group_options = array();
foreach (community_plus_groups() as $group_id => $group)
{
  $group_options[$group_id] = $group['name'];
}

$template->assign(array(
  'community_plus' => $conf['community_plus'],
  'COMMUNITY_PLUS_ALBUMS' => $album_options,
  'COMMUNITY_PLUS_GROUPS' => $group_options,
  'COMMUNITY_PLUS_IMPORT' => $import,
  'COMMUNITY_PLUS_CSS' => 'plugins/' . COMMUNITY_PLUS_ID . '/css/admin.css',
  'F_ACTION' => COMMUNITY_PLUS_ADMIN,
  'PWG_TOKEN' => get_pwg_token(),
  'ADMIN_PAGE_TITLE' => 'Community Plus',
  ));

$template->set_filename('community_plus_content', realpath(COMMUNITY_PLUS_PATH . 'admin/template/settings.tpl'));
$template->assign_var_from_handle('ADMIN_CONTENT', 'community_plus_content');
