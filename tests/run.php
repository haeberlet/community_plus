<?php
/**
 * Tests for the pure business rules. Needs no Piwigo and no database.
 *
 *   php tests/run.php
 */

if (PHP_SAPI !== 'cli')
{
  die('Hacking attempt!');
}

define('PHPWG_ROOT_PATH', './');
require dirname(__DIR__) . '/include/functions_logic.inc.php';

$failures = 0;
$checks = 0;

function check($label, $expected, $actual)
{
  global $failures, $checks;

  $checks++;
  if ($expected !== $actual)
  {
    $failures++;
    echo 'FAIL  ' . $label . "\n"
      . '      expected ' . var_export($expected, true) . "\n"
      . '      actual   ' . var_export($actual, true) . "\n";
  }
}

const NONE = COMMUNITY_PLUS_ROLE_NONE;
const CONTRIBUTE = COMMUNITY_PLUS_ROLE_CONTRIBUTE;
const EDIT = COMMUNITY_PLUS_ROLE_EDIT;
const MANAGE = COMMUNITY_PLUS_ROLE_MANAGE;
const OWNER = COMMUNITY_PLUS_ROLE_OWNER;

// --- tasks per role (KONZEPT.md 5.2) ------------------------------------------

check('contribute may upload', true, community_plus_can('upload', CONTRIBUTE));
check('contribute may create sub-albums', true, community_plus_can('create_subalbum', CONTRIBUTE));
check('contribute may delete own photos', true, community_plus_can('delete_own', CONTRIBUTE));
check('contribute may not edit others', false, community_plus_can('edit_others', CONTRIBUTE));
check('edit may edit others', true, community_plus_can('edit_others', EDIT));
check('edit may not add others', false, community_plus_can('add_others', EDIT));
check('manage may add others', true, community_plus_can('add_others', MANAGE));
check('manage may delete photos of others', true, community_plus_can('delete_others', MANAGE));
check('manage may edit the album', true, community_plus_can('edit_album', MANAGE));
check('manage may not move the album', false, community_plus_can('move_album', MANAGE));
check('manage may not delete the album', false, community_plus_can('delete_album', MANAGE));
check('manage may not manage rights', false, community_plus_can('manage_rights', MANAGE));
check('owner may move the album', true, community_plus_can('move_album', OWNER));
check('owner may delete the album', true, community_plus_can('delete_album', OWNER));
check('owner may manage rights', true, community_plus_can('manage_rights', OWNER));
check('no role, no upload', false, community_plus_can('upload', NONE));
check('unknown task is refused', false, community_plus_can('format_disk', OWNER));

// --- subjects -----------------------------------------------------------------

check('user key', 'u:7', community_plus_subject_key('user', 7));
check('group key', 'g:3', community_plus_subject_key('group', '3'));
check('all key', 'all', community_plus_subject_key('all', 99));
check('unknown subject type', null, community_plus_subject_key('guest', 1));
check('parse user', array('type' => 'user', 'id' => 7), community_plus_parse_subject('u:7'));
check('parse group', array('type' => 'group', 'id' => 3), community_plus_parse_subject('g:3'));
check('parse all', array('type' => 'all', 'id' => 0), community_plus_parse_subject('all'));
check('parse rejects zero id', null, community_plus_parse_subject('u:0'));
check('parse rejects garbage', null, community_plus_parse_subject('u:7;DROP'));
check('member subjects',
  array('u:7', 'g:3', 'g:4', 'all'),
  community_plus_user_subjects(7, array(3, 4), true));
check('non-member has no "all"',
  array('u:7'),
  community_plus_user_subjects(7, array(), false));

check('valid role', true, community_plus_valid_role(MANAGE));
check('role 0 is no valid entry', false, community_plus_valid_role(0));
check('role 5 is invalid', false, community_plus_valid_role(5));
check('string role is invalid', false, community_plus_valid_role('3'));

// --- effective role with inheritance (KONZEPT.md 5.1) -------------------------
// tree: 10 Jahresausstellung > 13 Runde 2 > 20 Auswahl; 60 Mitglieder > 65 Tom > 66 trash
$acl = array(
  10 => array('g:1' => MANAGE, 'u:2' => OWNER),
  13 => array('u:7' => OWNER, 'g:5' => EDIT),
  65 => array('u:7' => OWNER),
  );
$tom = array('u:7', 'g:1', 'all');
$lea = array('u:8', 'g:5', 'all');

check('own entry on the album',
  array('role' => OWNER, 'source' => 13),
  community_plus_effective_role(array(10, 13), $acl, $tom));
check('inherited from the parent',
  array('role' => MANAGE, 'source' => 10),
  community_plus_effective_role(array(10), $acl, $tom));
check('inherited down to a sub-album',
  array('role' => OWNER, 'source' => 13),
  community_plus_effective_role(array(10, 13, 20), $acl, $tom));
check('highest role over user and groups',
  array('role' => EDIT, 'source' => 13),
  community_plus_effective_role(array(10, 13), $acl, $lea));
check('no entry, no role',
  array('role' => NONE, 'source' => null),
  community_plus_effective_role(array(10, 13), $acl, array('u:9', 'all')));
check('trash inherits nothing',
  array('role' => NONE, 'source' => null),
  community_plus_effective_role(array(60, 65, 66), $acl, $tom, true));
check('"all members" entry counts for members',
  array('role' => CONTRIBUTE, 'source' => 1),
  community_plus_effective_role(array(1, 2), array(1 => array('all' => CONTRIBUTE)), array('u:9', 'all')));
check('"all members" entry not for non-members',
  array('role' => NONE, 'source' => null),
  community_plus_effective_role(array(1, 2), array(1 => array('all' => CONTRIBUTE)), array('u:9')));
check('on a tie the nearest album is the source',
  array('role' => OWNER, 'source' => 13),
  community_plus_effective_role(array(10, 13), array(10 => array('u:7' => OWNER), 13 => array('u:7' => OWNER)), array('u:7')));

// --- entries for the rights dialog (KONZEPT.md 12.8) --------------------------

check('inherited entries come from the parents only',
  array('g:1' => array('role' => MANAGE, 'source' => 10), 'u:2' => array('role' => OWNER, 'source' => 10)),
  community_plus_inherited_entries(array(10, 13), $acl));
check('inherited entries over several parents: highest, nearest on a tie',
  array(
    'g:1' => array('role' => MANAGE, 'source' => 10),
    'u:2' => array('role' => OWNER, 'source' => 10),
    'u:7' => array('role' => OWNER, 'source' => 13),
    'g:5' => array('role' => EDIT, 'source' => 13),
    ),
  community_plus_inherited_entries(array(10, 13, 20), $acl));
check('top album inherits nothing', array(), community_plus_inherited_entries(array(10), $acl));

check('new entry starts with contribute', CONTRIBUTE, community_plus_default_new_role(NONE));
check('new entry starts above the inherited role', OWNER, community_plus_default_new_role(MANAGE));
check('inherited owner: no entry possible', null, community_plus_default_new_role(OWNER));

check('all roles without inheritance',
  array(CONTRIBUTE, EDIT, MANAGE, OWNER),
  community_plus_selectable_roles(CONTRIBUTE, NONE));
check('only roles above the inherited one',
  array(OWNER),
  community_plus_selectable_roles(OWNER, MANAGE));
check('the current role stays selectable',
  array(EDIT, MANAGE, OWNER),
  community_plus_selectable_roles(EDIT, EDIT));

// --- protection rule (KONZEPT.md 5.1) ----------------------------------------

check('own only owner entry cannot be lowered',
  true,
  community_plus_change_protected(13, 'u:7', MANAGE, array(10, 13), $acl, $tom, false));
check('own only owner entry cannot be removed',
  true,
  community_plus_change_protected(13, 'u:7', 0, array(10, 13), $acl, $tom, false));
check('admins are exempt',
  false,
  community_plus_change_protected(13, 'u:7', 0, array(10, 13), $acl, $tom, true));
check('raising is never protected',
  false,
  community_plus_change_protected(13, 'u:7', OWNER, array(10, 13), $acl, $tom, false));
check('entries of others are not protected',
  false,
  community_plus_change_protected(13, 'g:5', 0, array(10, 13), $acl, $tom, false));
$two_ways = array(13 => array('u:7' => OWNER, 'g:1' => OWNER));
check('owner through two entries: one may go',
  false,
  community_plus_change_protected(13, 'u:7', 0, array(13), $two_ways, $tom, false));
check('owner also through a parent: the entry here may go',
  false,
  community_plus_change_protected(13, 'u:7', 0, array(10, 13), array(10 => array('u:7' => OWNER), 13 => array('u:7' => OWNER)), array('u:7'), false));

// --- visibility like the core (calculate_permissions) -------------------------

$public = array('id' => 1, 'status' => 'public', 'visible' => true);
$private = array('id' => 2, 'status' => 'private', 'visible' => true);
$locked = array('id' => 3, 'status' => 'public', 'visible' => false);

check('public chain is visible', true, community_plus_sees_album(array($public), array()));
check('private album needs a grant', false, community_plus_sees_album(array($public, $private), array()));
check('private album with grant', true, community_plus_sees_album(array($public, $private), array(2)));
check('private parent hides the child', false,
  community_plus_sees_album(array($private, array('id' => 4, 'status' => 'public', 'visible' => true)), array()));
check('locked album is hidden from members', false, community_plus_sees_album(array($locked), array()));
check('locked album is visible for admins', true, community_plus_sees_album(array($locked), array(), true));
check('private album hidden from admins without grant', false, community_plus_sees_album(array($private), array(), true));

// --- members (KONZEPT.md 5.3, 7.1) ----------------------------------------------

$conf_all = community_plus_normalize_conf(array('home_albums' => true, 'home_for' => 'all'));
$conf_groups = community_plus_normalize_conf(array('home_albums' => true, 'home_for' => 'groups', 'home_groups' => array(3)));
$conf_off = community_plus_normalize_conf(array('home_albums' => false, 'home_for' => 'groups', 'home_groups' => array(3)));
check('settings: group members hidden by default', false, $conf_all['group_members_visible']);
check('settings: group members visible', true, community_plus_normalize_conf(array('group_members_visible' => true))['group_members_visible']);

check('registered user is a member', true, community_plus_is_member('normal', array(), $conf_all));
check('guest is no member', false, community_plus_is_member('guest', array(), $conf_all));
check('generic user is no member', false, community_plus_is_member('generic', array(), $conf_all));
check('admin is a member', true, community_plus_is_member('admin', array(), $conf_all));
check('member by group', true, community_plus_is_member('normal', array(5, 3), $conf_groups));
check('not in the group', false, community_plus_is_member('normal', array(5), $conf_groups));
check('without home albums every registered user is a member', true, community_plus_is_member('normal', array(), $conf_off));

// --- configuration --------------------------------------------------------------

check('defaults',
  array('home_albums' => false, 'home_parent' => 0, 'home_for' => 'all', 'home_groups' => array(), 'trash_days' => 28, 'group_members_visible' => false, 'imported_on' => ''),
  community_plus_normalize_conf(null));
check('trash days are limited',
  365,
  community_plus_normalize_conf(array('trash_days' => '9999'))['trash_days']);
check('trash days at least one',
  1,
  community_plus_normalize_conf(array('trash_days' => '-3'))['trash_days']);
check('unknown "for" falls back to all',
  'all',
  community_plus_normalize_conf(array('home_for' => 'everybody'))['home_for']);
check('group ids cleaned',
  array(3, 5),
  community_plus_normalize_conf(array('home_groups' => array('3', 0, 'x', 5, 3)))['home_groups']);

// --- takeover from Community (KONZEPT.md 12.11) ---------------------------------

function perm($over)
{
  return array_merge(array(
    'id' => 1, 'type' => 'group', 'subject_id' => 3, 'category_id' => 40, 'cat_exists' => true,
    'recursive' => true, 'create_subcategories' => true, 'moderated' => false, 'limited' => false,
    'user_album' => false,
    ), $over);
}

$plan = community_plus_import_plan(
  array(
    perm(array('id' => 1)),
    perm(array('id' => 2, 'type' => 'any_registered_user', 'subject_id' => null, 'category_id' => 41)),
    perm(array('id' => 3, 'type' => 'user', 'subject_id' => 8, 'category_id' => 42, 'recursive' => false)),
    perm(array('id' => 4, 'type' => 'user', 'subject_id' => 9, 'category_id' => 43, 'moderated' => true, 'limited' => true)),
    perm(array('id' => 5, 'type' => 'any_visitor', 'subject_id' => null, 'category_id' => 44)),
    perm(array('id' => 6, 'category_id' => 412, 'cat_exists' => false)),
    perm(array('id' => 7, 'category_id' => null)),
    perm(array('id' => 8, 'type' => 'any_registered_user', 'subject_id' => null, 'category_id' => null, 'user_album' => true)),
    perm(array('id' => 9, 'type' => 'user', 'subject_id' => 5, 'category_id' => 45, 'create_subcategories' => false)),
    ),
  array(array('user_id' => 7, 'cat_id' => 65), array('user_id' => 8, 'cat_id' => 66)),
  array('user_albums' => true, 'user_albums_parent' => 60),
  array(),
  array(8)
  );

$by_ref = array();
foreach ($plan['rows'] as $row)
{
  if ('home_rule' == $row['kind'])
  {
    $key = 'home';
  }
  elseif ('user_album' == $row['kind'])
  {
    $key = 'album:'.$row['ref']['user_id'];
  }
  else
  {
    $key = $row['kind'].':'.$row['ref']['id'];
  }
  $by_ref[$key] = array($row['status'], $row['notes']);
}

check('group permission becomes contribute', array('ok', array()), $by_ref['permission:1']);
check('all registered users become "all members"', array('ok', array()), $by_ref['permission:2']);
check('not recursive is extended', array('extended', array('not_recursive')), $by_ref['permission:3']);
check('moderation and limits are simplified', array('simplified', array('moderation', 'limits')), $by_ref['permission:4']);
check('guests are skipped', array('skipped', array('guests')), $by_ref['permission:5']);
check('missing album is skipped', array('skipped', array('missing_album')), $by_ref['permission:6']);
check('whole gallery is skipped', array('skipped', array('whole_gallery')), $by_ref['permission:7']);
check('upload into the user album is covered by the home album', array('ok', array()), $by_ref['user_album_permission:8']);
check('home album rule from all registered users', array('ok', array()), $by_ref['home']);
check('no sub-albums is extended', array('extended', array('no_subalbums')), $by_ref['permission:9']);
check('user album becomes home album', array('ok', array()), $by_ref['album:7']);

check('entries to write',
  array(
    array(65, 'u:7', OWNER),
    array(66, 'u:8', OWNER),
    array(40, 'g:3', CONTRIBUTE),
    array(41, 'all', CONTRIBUTE),
    array(42, 'u:8', CONTRIBUTE),
    array(43, 'u:9', CONTRIBUTE),
    array(45, 'u:5', CONTRIBUTE),
    ),
  $plan['acl']);
check('home albums to write, not for users who have one',
  array(array(7, 65)),
  $plan['home']);
check('home album setting from Community',
  array('home_albums' => true, 'home_parent' => 60, 'home_for' => 'all', 'home_groups' => array()),
  $plan['settings']);

$again = community_plus_import_plan(
  array(perm(array('id' => 1))),
  array(array('user_id' => 7, 'cat_id' => 65)),
  array('user_albums' => false, 'user_albums_parent' => 0),
  array(40 => array('g:3' => MANAGE), 65 => array('u:7' => OWNER)),
  array(7)
  );
check('repeating changes nothing', array(), $again['acl']);
check('repeating writes no home album', array(), $again['home']);
check('repeated rows are marked done', array('done', 'done'), array_map(function ($row) { return $row['status']; }, $again['rows']));
check('no setting without Community user albums', null, $again['settings']);

// Community gives a user album to everybody with any permission except guests
$groups_rule = community_plus_import_plan(
  array(
    perm(array('id' => 1, 'type' => 'group', 'subject_id' => 3, 'category_id' => 40)),
    perm(array('id' => 2, 'type' => 'user', 'subject_id' => 4, 'category_id' => null, 'user_album' => true)),
    perm(array('id' => 3, 'type' => 'any_visitor', 'subject_id' => null, 'category_id' => 41)),
    ),
  array(),
  array('user_albums' => true, 'user_albums_parent' => 0),
  array(),
  array()
  );
check('user albums for groups become the group setting',
  array('home_albums' => true, 'home_parent' => 0, 'home_for' => 'groups', 'home_groups' => array(3)),
  $groups_rule['settings']);
check('single users with user albums are noted',
  array('simplified', array('single_user_home')),
  array($groups_rule['rows'][0]['status'], $groups_rule['rows'][0]['notes']));

$users_only = community_plus_import_plan(
  array(perm(array('id' => 1, 'type' => 'user', 'subject_id' => 4, 'category_id' => 40))),
  array(),
  array('user_albums' => true, 'user_albums_parent' => 0),
  array(),
  array()
  );
check('user albums for single users only: no setting', null, $users_only['settings']);
check('user albums for single users only: rule skipped',
  array('skipped', array('single_user_home')),
  array($users_only['rows'][0]['status'], $users_only['rows'][0]['notes']));

// --- home albums (KONZEPT.md 7.1) -----------------------------------------------

$home_on = community_plus_normalize_conf(array('home_albums' => true));
$home_off = community_plus_normalize_conf(array('home_albums' => false));
check('member without home album gets one', 'create', community_plus_home_album_action($home_on, true, false, false, true));
check('existing home album stays', 'none', community_plus_home_album_action($home_on, true, true, true, true));
check('deleted home album comes back', 'recreate', community_plus_home_album_action($home_on, true, true, false, true));
check('no home albums when switched off', 'none', community_plus_home_album_action($home_off, true, false, false, true));
check('switched off keeps existing ones untouched', 'none', community_plus_home_album_action($home_off, true, true, true, true));
check('non-members get none', 'none', community_plus_home_album_action($home_on, false, false, false, true));
check('missing location: none', 'none', community_plus_home_album_action($home_on, true, false, false, false));
check('album of Community is taken over', 'adopt', community_plus_home_album_action($home_on, true, false, false, true, true, true));
check('Community will create one: wait', 'wait', community_plus_home_album_action($home_on, true, false, false, true, false, true));
check('deleted home album, Community active: take its album', 'adopt', community_plus_home_album_action($home_on, true, true, false, true, true, true));
check('existing home album wins over Community', 'none', community_plus_home_album_action($home_on, true, true, true, true, true, true));
check('Community album, but home albums off', 'none', community_plus_home_album_action($home_off, true, false, false, true, true, true));

// --- empty albums (KONZEPT.md 11) -----------------------------------------------
// 1 Community > 44 Alice (empty) > 50 Runde (empty); 7 private album; 9 storage album
$up = array(44 => array(1, 44), 50 => array(1, 44, 50), 60 => array(7, 60), 9 => array(1, 44, 9), 70 => array(70));
check('empty album with own role is shown',
  array(44, 50),
  community_plus_visible_empty_albums(array(44, 50, 7, 60, 9, 70), array(7), $up, array(44), array(9)));
check('role inherited from a parent counts',
  array(44, 50),
  community_plus_visible_empty_albums(array(44, 50), array(), $up, array(1), array()));
check('really forbidden albums stay hidden',
  array(),
  community_plus_visible_empty_albums(array(7, 60), array(7), $up, array(7, 60), array()));
check('below a really forbidden parent stays hidden',
  array(),
  community_plus_visible_empty_albums(array(60), array(7), $up, array(60), array()));
check('without a role nothing is shown',
  array(),
  community_plus_visible_empty_albums(array(44, 50, 70), array(), $up, array(), array()));
check('the storage album is never shown',
  array(44),
  community_plus_visible_empty_albums(array(44, 9), array(), $up, array(1), array(9)));

// --- album names --------------------------------------------------------------------

check('name is trimmed', 'Runde 3', community_plus_clean_album_name('  Runde   3 '));
check('tags are removed', 'Runde 3', community_plus_clean_album_name('<b>Runde</b> 3'));
check('only blanks give nothing', '', community_plus_clean_album_name("  \n "));
check('long names are cut', 255, strlen(community_plus_clean_album_name(str_repeat('a', 300))));

// --- upload (KONZEPT.md 6) ---------------------------------------------------------

$lr = '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF><rdf:Description rdf:about="">'
  .'<dc:title><rdf:Alt><rdf:li xml:lang="x-default">Morgennebel &amp; Bastei</rdf:li></rdf:Alt></dc:title>'
  .'<dc:subject><rdf:Bag><rdf:li>Nebel</rdf:li></rdf:Bag></dc:subject></rdf:Description></rdf:RDF></x:xmpmeta>';
check('XMP title from Lightroom', 'Morgennebel & Bastei', community_plus_xmp_title($lr));
check('XMP title with several languages takes x-default',
  'Fähre',
  community_plus_xmp_title('<dc:title><rdf:Alt><rdf:li xml:lang="en">Ferry</rdf:li><rdf:li xml:lang="x-default">Fähre</rdf:li></rdf:Alt></dc:title>'));
check('XMP title in attribute form', 'Elbe', community_plus_xmp_title('<rdf:Description dc:title="Elbe" dc:format="image/jpeg"/>'));
check('no XMP title', null, community_plus_xmp_title('<x:xmpmeta><dc:creator>Tom</dc:creator></x:xmpmeta>'));
check('empty XMP title', null, community_plus_xmp_title('<dc:title><rdf:Alt><rdf:li xml:lang="x-default">  </rdf:li></rdf:Alt></dc:title>'));
check('not a string', null, community_plus_xmp_title(null));

check('duplicate already in the album', 'already_here', community_plus_duplicate_decision(true, true, OWNER));
check('own duplicate is added with contribute', 'add', community_plus_duplicate_decision(false, true, CONTRIBUTE));
check('duplicate of others needs manage', 'skip', community_plus_duplicate_decision(false, false, EDIT));
check('duplicate of others with manage is added', 'add', community_plus_duplicate_decision(false, false, MANAGE));
check('no role, no adding', 'skip', community_plus_duplicate_decision(false, true, NONE));

check('valid upload id', true, community_plus_valid_upload_id('a1b2c3d4e5f6a7b8'));
check('upload id too short', false, community_plus_valid_upload_id('abc'));
check('upload id with path', false, community_plus_valid_upload_id('../../etc/passwd0000'));
check('extension fits: JPEG named .jpg', true, community_plus_extension_fits('a.jpg', 'image/jpeg'));
check('extension fits: upper case .JPG', true, community_plus_extension_fits('IMG_1.JPG', 'image/jpeg'));
check('extension fits: JPEG named .jpeg', true, community_plus_extension_fits('a.b.jpeg', 'image/jpeg'));
check('extension fits: PNG named .jpg', false, community_plus_extension_fits('shot.jpg', 'image/png'));
check('extension fits: WebP named .jpg', false, community_plus_extension_fits('web.jpg', 'image/webp'));
check('extension fits: JPEG named .png', false, community_plus_extension_fits('a.png', 'image/jpeg'));
check('extension fits: no type found', false, community_plus_extension_fits('a.jpg', false));
check('extension fits: list of Piwigo 17', false, community_plus_extension_fits('a.gif', 'image/png', array('gif' => array('image/gif'))));
check('extension fits: unknown extension passes like in the core', true, community_plus_extension_fits('a.xyz', 'image/png'));

// --- actions on photos (KONZEPT.md 5.2, 5.3, 5.4, 7.3, 7.4, 12.3) ----------------------

check('own photo with contribute: remove, move, delete, hand over',
  array('remove' => true, 'move' => true, 'delete' => true, 'transfer' => true),
  community_plus_photo_actions(true, CONTRIBUTE, false, true));
check('photo of others with contribute: nothing',
  array('remove' => false, 'move' => false, 'delete' => false, 'transfer' => false),
  community_plus_photo_actions(false, CONTRIBUTE, false, true));
check('photo of others with manage: remove and move only, no delete',
  array('remove' => true, 'move' => true, 'delete' => false, 'transfer' => false),
  community_plus_photo_actions(false, MANAGE, false, true));
check('admin deletes and hands over photos of others',
  array('remove' => true, 'move' => true, 'delete' => true, 'transfer' => true),
  community_plus_photo_actions(false, OWNER, true, true));
check('search results: no remove and move, delete and handing over stay',
  array('remove' => false, 'move' => false, 'delete' => true, 'transfer' => true),
  community_plus_photo_actions(true, OWNER, false, false));
check('own photo in "Meine Fotos" without a role: delete',
  array('remove' => false, 'move' => false, 'delete' => true, 'transfer' => true),
  community_plus_photo_actions(true, 0, false, false));

check('own photo to album with contribute', true, community_plus_can_add_to(true, CONTRIBUTE));
check('photo of others to album with edit: no', false, community_plus_can_add_to(false, EDIT));
check('photo of others to album with manage', true, community_plus_can_add_to(false, MANAGE));

// --- delete: reach (KONZEPT.md 7.4) ---------------------------------------------------
// 13 Runde 2 (manage), 30 Kalender (contribute), 80 Vereinsheft (no role, not seen), 99 storage
$roles = array(13 => MANAGE, 30 => CONTRIBUTE, 12 => 0);
check('delete takes the photo out of albums with a role, copies elsewhere stay',
  array('scope' => array(13, 30), 'stay' => array(12, 80)),
  community_plus_delete_scope(array(13, 30, 80, 12), $roles, false, 99, 0));
check('admins delete from all albums, also without access',
  array('scope' => array(13, 80), 'stay' => array()),
  community_plus_delete_scope(array(13, 80, 99), array(), true, 99, 0));
check('the physical album of a synchronised photo stays',
  array('scope' => array(30), 'stay' => array(13)),
  community_plus_delete_scope(array(13, 30), $roles, false, 99, 13));
check('a photo in no album: nothing to take out',
  array('scope' => array(), 'stay' => array()),
  community_plus_delete_scope(array(99), $roles, false, 99, 0));

// --- Meine Fotos (KONZEPT.md 7.2) --------------------------------------------------------
check('own photo in an album with contribute', true, community_plus_in_my_photos(true, array(30, 80), $roles, false));
check('own photo only with organisers: handed-out print', false, community_plus_in_my_photos(true, array(80), $roles, false));
check('own photo in an album without role there', false, community_plus_in_my_photos(true, array(12), $roles, false));
check('own photo in no album', true, community_plus_in_my_photos(true, array(), $roles, false));
check('own photo in no album but in a trash', false, community_plus_in_my_photos(true, array(), $roles, true));
check('photo of others never', false, community_plus_in_my_photos(false, array(30), $roles, false));

check('photo in no album hangs at the storage album', true, community_plus_needs_storage(array()));
check('photo in an album does not', false, community_plus_needs_storage(array(13)));

// --- restore (KONZEPT.md 7.5) --------------------------------------------------------
check('restore: back where a role is left, deleted and foreign albums skipped',
  array('back' => array(13, 30), 'gone' => array(3), 'norole' => array(12)),
  community_plus_restore_targets(array(13, 3, 30, 12), array(12, 13, 30), $roles));

$day = 86400;
check('just deleted: full period', 28, community_plus_trash_days_left(1000000, 1000000 + 3600, 28));
check('one day later', 27, community_plus_trash_days_left(1000000, 1000000 + $day + 10, 28));
check('period over: due', 0, community_plus_trash_days_left(1000000, 1000000 + 40 * $day, 28));
check('shorter period counts for old entries too', 0, community_plus_trash_days_left(1000000, 1000000 + 10 * $day, 7));

check('photo in a visible album is seen', true, community_plus_sees_photo(array(5, 7), array(7), 0, 0));
check('photo only in forbidden albums is not seen', false, community_plus_sees_photo(array(7), array(7, 9), 0, 0));
check('privacy level above the user hides the photo', false, community_plus_sees_photo(array(5), array(), 4, 2));

check('recent albums: new first', array(9, 3, 4), community_plus_push_recent(array(3, 4), 9));
check('recent albums: no repetition', array(4, 3, 9), community_plus_push_recent(array(3, 4, 9), 4));
check('recent albums: at most five', array(1, 2, 3, 4, 5), community_plus_push_recent(array(2, 3, 4, 5, 6, 7), 1));


// --- photo page: side panel (KONZEPT.md 5.4, 12.6) ---------------------------------
check('own photo with contribute here and where it is placed: everything',
  array('caption' => true, 'photo' => true), community_plus_edit_rights(true, CONTRIBUTE, array(CONTRIBUTE), false));
check('own photo added to an album of someone else: caption there needs a role there',
  array('caption' => false, 'photo' => true), community_plus_edit_rights(true, NONE, array(CONTRIBUTE), false));
check('photo of others in my home album: only its caption here',
  array('caption' => true, 'photo' => false), community_plus_edit_rights(false, OWNER, array(NONE), false));
check('photo of others with contribute: nothing',
  array('caption' => false, 'photo' => false), community_plus_edit_rights(false, CONTRIBUTE, array(CONTRIBUTE), false));
check('photo of others with edit where it is placed: author and tags from any album',
  array('caption' => false, 'photo' => true), community_plus_edit_rights(false, CONTRIBUTE, array(NONE, EDIT), false));
check('own photo placed in no album: the contributor changes author and tags',
  array('caption' => true, 'photo' => true), community_plus_edit_rights(true, CONTRIBUTE, array(), false));
check('photo of others placed in no album: adding gives no rights',
  array('caption' => true, 'photo' => false), community_plus_edit_rights(false, OWNER, array(), false));
check('admins change everything', array('caption' => true, 'photo' => true), community_plus_edit_rights(false, NONE, array(), true));

check('caption: bold and italic stay', 'Das <b>beste</b> <i>Foto</i>', community_plus_clean_caption(' Das <b>beste</b> <i>Foto</i> ', false));
check('caption: no attributes', '<b>x</b>', community_plus_clean_caption('<b onmouseover="alert(1)">x</b>', false));
check('caption: no scripts', 'alert(1)', community_plus_clean_caption('<script>alert(1)</script>', false));
check('caption: no links', 'Seite', community_plus_clean_caption('<a href="javascript:x">Seite</a>', false));
check('caption: a lone smaller sign stays', 'Preis < 5 Euro', community_plus_clean_caption('Preis < 5 Euro', false));
check('caption: empty is null', null, community_plus_clean_caption("  \n ", false));
check('caption: admins keep HTML', '<a href="x">y</a>', community_plus_clean_caption('<a href="x">y</a>', true));
check('caption: limited length', 'abc', community_plus_clean_caption('abcdef', false, 3));
check('caption: lines stay', "a\nb", community_plus_clean_caption("a\r\nb", false));
check('author: one line, no tags', 'Anna Krüger', community_plus_clean_author("<b>Anna</b>\n  Krüger "));
check('author: empty is null', null, community_plus_clean_author(' '));
check('caption: double quotes cannot end an attribute', "T\u{201C} onmouseover=\u{201D}alert(1)", community_plus_clean_caption('T" onmouseover="alert(1)', false));
check('caption: admins with HTML keep quotes', '<a href="x">y</a>', community_plus_clean_caption('<a href="x">y</a>', true));
check('author: double quotes become typographic', "Anna \u{201C}Nanni\u{201D} K.", community_plus_clean_author('Anna "Nanni" K.'));
check('album name: double quotes', "XSS\u{201C} x=\u{201D}", community_plus_clean_album_name('XSS" x="'));
check('album name: apostrophe stays', "Anna's Fotos", community_plus_clean_album_name("Anna's Fotos"));
check('cut: long text', 'abc', community_plus_cut('abcdef', 3));
check('cut: short text unchanged', 'abc', community_plus_cut('abc', 5));

// --- permalinks (KONZEPT.md 8, 12.10) -----------------------------------------

check('permalink typing: umlauts and spaces', 'jahresausstellung-gruesse-', community_plus_permalink_chars('Jahresausstellung Grüße '));
check('permalink typing: no slash, accents', 'cafe-a-b', community_plus_permalink_chars('Café/a  b'));
check('permalink typing: ß', 'strasse', community_plus_permalink_chars('Straße'));
check('permalink: clean trims dashes', 'runde-2', community_plus_permalink_clean(' – Runde 2! '));
check('permalink: valid', true, community_plus_permalink_valid('kalender-2026'));
check('permalink: numeric is not valid', false, community_plus_permalink_valid('2026'));
check('permalink: digits and dash not valid', false, community_plus_permalink_valid('2026-kalender'));
check('permalink: empty not valid', false, community_plus_permalink_valid(''));
check('permalink: uncleaned not valid', false, community_plus_permalink_valid('Kalender'));
check('permalink from name: year to the end', 'kalender-2026', community_plus_permalink_from_name('2026 Kalender'));
check('permalink from name: date to the end', 'ausflug-2026-05-01', community_plus_permalink_from_name('2026-05-01 Ausflug'));
check('permalink from name: plain', 'runde-2', community_plus_permalink_from_name('Runde 2'));
check('permalink from name: numbers only', 'album-2026', community_plus_permalink_from_name('2026'));
check('permalink from name: nothing usable', 'album', community_plus_permalink_from_name('???'));
check('permalink from name: year then numbers', 'album-2026-3', community_plus_permalink_from_name('2026 3'));
$taken = array('runde-2' => true, 'runde-2-jahresausstellung-2026' => true, 'x' => true, 'x-2' => true);
$is_taken = function ($p) use ($taken) { return isset($taken[$p]); };
check('permalink free: wanted', 'runde-3', community_plus_permalink_free('runde-3', 'jahresausstellung-2026', $is_taken));
check('permalink free: parent appended', 'runde-2-kalender-2026', community_plus_permalink_free('runde-2', 'kalender-2026', $is_taken));
check('permalink free: then a number', 'runde-2-jahresausstellung-2026-2', community_plus_permalink_free('runde-2', 'jahresausstellung-2026', $is_taken));
check('permalink free: no parent', 'x-3', community_plus_permalink_free('x', '', $is_taken));

// --- order of an album (12.12) -------------------------------------------------------

check('order: manual', 'manual', community_plus_album_order_key('rank ASC'));
check('order: manual as the core writes it', 'manual', community_plus_album_order_key('`rank` ASC'));
check('order: manual is stored quoted (MySQL 8)', '`rank` ASC', community_plus_album_orders()['manual']);
check('order: case and spaces', 'date_desc', community_plus_album_order_key(' date_creation  desc'));
check('order: gallery default', 'default', community_plus_album_order_key(null));
check('order: chosen by an admin', 'other', community_plus_album_order_key('hit DESC'));
check('ranks: new order, hidden photos at the end', array(3, 1, 2, 4), community_plus_rank_order(array(3, 1, 2), array(1, 2, 4, 3)));
$old = array('g:1' => array('role' => 1, 'source' => 5), 'u:7' => array('role' => 3, 'source' => 5), 'all' => array('role' => 1, 'source' => 2));
$new = array('u:7' => array('role' => 3, 'source' => 9), 'u:8' => array('role' => 4, 'source' => 9));
check('move: changed inherited roles, all and groups first',
  array('all' => array('from' => 1, 'to' => 0), 'g:1' => array('from' => 1, 'to' => 0), 'u:8' => array('from' => 0, 'to' => 4)),
  community_plus_inherit_changes($old, $new));
check('move: nothing changes', array(), community_plus_inherit_changes($old, $old));
check('move target: another album', true, community_plus_valid_album_target(7, array(1, 7), 9, array(1, 9), false));
check('move target: not the current parent', false, community_plus_valid_album_target(7, array(1, 7), 1, array(1), false));
check('move target: not below itself', false, community_plus_valid_album_target(7, array(1, 7), 8, array(1, 7, 8), false));
check('move target: not into itself', false, community_plus_valid_album_target(7, array(1, 7), 7, array(1, 7), false));
check('move target: top level only for admins', false, community_plus_valid_album_target(7, array(1, 7), 0, array(), false));
check('move target: top level for admins', true, community_plus_valid_album_target(7, array(1, 7), 0, array(), true));
check('move target: already at the top', false, community_plus_valid_album_target(7, array(7), 0, array(), true));
check('ranks: unknown and double photos ignored', array(2, 1, 3), community_plus_rank_order(array(2, 9, 2, 1), array(1, 2, 3)));

// ---------------------------------------------------------------------------------

echo $checks . ' checks, ' . $failures . ' failures' . "\n";
exit($failures ? 1 : 0);
