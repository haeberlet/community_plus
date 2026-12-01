<?php
defined('COMMUNITY_PLUS_PATH') or die('Hacking attempt!');

// admin.php?page=plugin-community_plus -> settings and takeover from Community

check_status(ACCESS_ADMINISTRATOR);

include(COMMUNITY_PLUS_PATH . 'admin/settings.php');
