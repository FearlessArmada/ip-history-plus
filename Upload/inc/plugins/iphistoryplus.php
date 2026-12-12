<?php
/**
 * IP History Logs + Privacy Shield for MyBB 1.8
 *
 * 1. Keeps a history of every IP address / user agent a registered member uses
 *    while browsing (not only when they post), viewable and searchable in
 *    ACP -> Tools & Maintenance -> IP History Logs.
 * 2. "Privacy shield": selected users and/or usergroups (e.g. Administrators)
 *    never have their real IP address written to ANY MyBB table. MyBB's own
 *    get_ip() is overridden for them, so sessions, posts, PMs, logs, ratings,
 *    poll votes, search logs, admin sessions, users.lastip etc. only ever
 *    receive the placeholder 0.0.0.0.
 * 3. Existing IP records of those users are wiped from every core table
 *    (on activation, whenever the settings are saved, on demand, and by an
 *    hourly scheduled task as a safety net).
 *
 * Requires MyBB 1.8.x, PHP 7.0+.
 */

if(!defined('IN_MYBB'))
{
	die('Direct initialization of this file is not allowed.');
}

define('IPHISTORYPLUS_VERSION', '1.0.0');
define('IPHISTORYPLUS_ANON_IP', '0.0.0.0');

// Plugin files are included from inside pluginSystem::load(), so pull in globals.
global $mybb, $plugins;

// Tell MyBB's DB layer that our ip column is binary (like the core IP columns).
$mybb->binary_fields['iphistoryplus'] = array('ip' => true);

$plugins->add_hook('get_ip', 'iphistoryplus_get_ip');
$plugins->add_hook('datahandler_login_complete_end', 'iphistoryplus_frontend_login');
$plugins->add_hook('admin_login_success', 'iphistoryplus_admin_login');
$plugins->add_hook('global_end', 'iphistoryplus_log_visit');
$plugins->add_hook('datahandler_user_delete_end', 'iphistoryplus_user_delete');

if(defined('IN_ADMINCP'))
{
	$plugins->add_hook('admin_tools_action_handler', 'iphistoryplus_admin_action_handler');
	$plugins->add_hook('admin_tools_menu_logs', 'iphistoryplus_admin_menu');
	$plugins->add_hook('admin_tools_permissions', 'iphistoryplus_admin_permissions');
	$plugins->add_hook('admin_config_settings_change_commit', 'iphistoryplus_settings_saved');
	$plugins->add_hook('admin_tools_adminlog_begin', 'iphistoryplus_load_admin_lang');
}

/* ------------------------------------------------------------------------ */
/* Plugin management                                                        */
/* ------------------------------------------------------------------------ */

function iphistoryplus_info()
{
	global $lang;
	$lang->load('iphistoryplus', false, true);

	return array(
		'name'          => 'IP History Logs + Privacy Shield',
		'description'   => isset($lang->iphistoryplus_desc) ? $lang->iphistoryplus_desc : 'Logs every IP / user agent change of members and keeps the IPs of selected users (e.g. admins) out of the database entirely.',
		'website'       => '',
		'author'        => '',
		'authorsite'    => '',
		'version'       => IPHISTORYPLUS_VERSION,
		'compatibility' => '18*',
		'codename'      => 'iphistoryplus',
	);
}

function iphistoryplus_is_installed()
{
	global $db;
	return $db->table_exists('iphistoryplus');
}

function iphistoryplus_install()
{
	global $db;

	iphistoryplus_uninstall(); // clean slate if a previous install was left behind

	$table = TABLE_PREFIX.'iphistoryplus';
	switch($db->type)
	{
		case 'pgsql':
			$db->write_query("CREATE TABLE {$table} (
				id serial,
				uid int NOT NULL default '0',
				ip bytea NOT NULL default '',
				useragent varchar(200) NOT NULL default '',
				page varchar(255) NOT NULL default '',
				hits int NOT NULL default '1',
				firstseen int NOT NULL default '0',
				lastseen int NOT NULL default '0',
				PRIMARY KEY (id)
			)");
			$db->write_query("CREATE INDEX {$table}_uid ON {$table} (uid, id)");
			$db->write_query("CREATE INDEX {$table}_ip ON {$table} (ip)");
			$db->write_query("CREATE INDEX {$table}_lastseen ON {$table} (lastseen)");
			break;

		case 'sqlite':
			$db->write_query("CREATE TABLE {$table} (
				id INTEGER PRIMARY KEY,
				uid int NOT NULL default '0',
				ip blob(16) NOT NULL default '',
				useragent varchar(200) NOT NULL default '',
				page varchar(255) NOT NULL default '',
				hits int NOT NULL default '1',
				firstseen int NOT NULL default '0',
				lastseen int NOT NULL default '0'
			)");
			$db->write_query("CREATE INDEX {$table}_uid ON {$table} (uid, id)");
			$db->write_query("CREATE INDEX {$table}_ip ON {$table} (ip)");
			$db->write_query("CREATE INDEX {$table}_lastseen ON {$table} (lastseen)");
			break;

		default: // mysql / mysqli
			$db->write_query("CREATE TABLE {$table} (
				id int unsigned NOT NULL auto_increment,
				uid int unsigned NOT NULL default '0',
				ip varbinary(16) NOT NULL default '',
				useragent varchar(200) NOT NULL default '',
				page varchar(255) NOT NULL default '',
				hits int unsigned NOT NULL default '1',
				firstseen int unsigned NOT NULL default '0',
				lastseen int unsigned NOT NULL default '0',
				PRIMARY KEY (id),
				KEY uid (uid, id),
				KEY ip (ip),
				KEY lastseen (lastseen)
			) ENGINE=InnoDB".$db->build_create_table_collation());
	}

	// Settings
	$gid = $db->insert_query('settinggroups', array(
		'name'        => 'iphistoryplus',
		'title'       => $db->escape_string('IP History Logs + Privacy Shield'),
		'description' => $db->escape_string('Settings for IP history logging and for keeping selected users\' IP addresses out of the database.'),
		'disporder'   => 100,
		'isdefault'   => 0,
	));

	$settings = array(
		'iphistoryplus_enabled' => array(
			'title'       => 'Enable IP history logging',
			'description' => 'Record a history entry whenever a logged-in member browses with a new IP address (and optionally user agent).',
			'optionscode' => 'yesno',
			'value'       => '1',
		),
		'iphistoryplus_mode' => array(
			'title'       => 'Create a new entry when…',
			'description' => 'When should a new history row be started? Otherwise the latest row\'s hit counter and "last seen" time are updated.',
			'optionscode' => "select\nip=The IP address changes\nipua=The IP address or the user agent changes",
			'value'       => 'ipua',
		),
		'iphistoryplus_prune_days' => array(
			'title'       => 'Prune history older than (days)',
			'description' => 'History rows whose "last seen" time is older than this many days are removed by the scheduled task. 0 = keep forever.',
			'optionscode' => 'numeric',
			'value'       => '0',
		),
		'iphistoryplus_exempt_groups' => array(
			'title'       => 'Privacy shield: usergroups',
			'description' => 'Members of these usergroups (primary or additional) NEVER have their IP address stored anywhere in the database; MyBB records 0.0.0.0 instead. Their existing IP records are wiped.',
			'optionscode' => 'groupselect',
			'value'       => '4',
		),
		'iphistoryplus_exempt_uids' => array(
			'title'       => 'Privacy shield: individual user IDs',
			'description' => 'Comma-separated list of user IDs that are shielded in addition to the usergroups above, e.g. <code>1,25,310</code>.',
			'optionscode' => 'text',
			'value'       => '',
		),
		'iphistoryplus_autowipe' => array(
			'title'       => 'Wipe old IP records of shielded users automatically',
			'description' => 'Replace every stored IP address of shielded users with 0.0.0.0 (users, posts, private messages, sessions, admin sessions, admin/moderator logs, mail logs, search logs, thread ratings, poll votes) and delete their IP history. Runs on activation, when these settings are saved and hourly via the scheduled task. This cannot be undone.',
			'optionscode' => 'yesno',
			'value'       => '1',
		),
		'iphistoryplus_cloudflare' => array(
			'title'       => 'Cloudflare support',
			'description' => 'Use the visitor IP from the CF-Connecting-IP header. Only enable this if your forum is behind Cloudflare.',
			'optionscode' => 'yesno',
			'value'       => '0',
		),
		'iphistoryplus_cloudflare_verify' => array(
			'title'       => 'Only trust CF-Connecting-IP from Cloudflare addresses',
			'description' => 'Ignore the header unless the request really comes from a Cloudflare IP range (prevents visitors from spoofing their IP). Disable only if your origin is firewalled to Cloudflare and the built-in ranges are out of date.',
			'optionscode' => 'yesno',
			'value'       => '1',
		),
	);

	$order = 1;
	foreach($settings as $name => $setting)
	{
		$db->insert_query('settings', array(
			'name'        => $db->escape_string($name),
			'title'       => $db->escape_string($setting['title']),
			'description' => $db->escape_string($setting['description']),
			'optionscode' => $db->escape_string($setting['optionscode']),
			'value'       => $db->escape_string($setting['value']),
			'disporder'   => $order++,
			'gid'         => (int)$gid,
		));
	}
	rebuild_settings();

	// Scheduled task (prune + wipe safety net), enabled on activation
	require_once MYBB_ROOT.'inc/functions_task.php';
	$task = array(
		'title'       => 'IP History Logs + Privacy Shield',
		'description' => 'Prunes old IP history and wipes stored IP addresses of shielded users.',
		'file'        => 'iphistoryplus',
		'minute'      => '17',
		'hour'        => '*',
		'day'         => '*',
		'month'       => '*',
		'weekday'     => '*',
		'enabled'     => 0,
		'logging'     => 1,
		'locked'      => 0,
	);
	$task['nextrun'] = fetch_next_run($task);
	foreach($task as $k => $v)
	{
		$task[$k] = is_string($v) ? $db->escape_string($v) : $v;
	}
	$db->insert_query('tasks', $task);
}

function iphistoryplus_uninstall()
{
	global $db;

	if($db->table_exists('iphistoryplus'))
	{
		$db->drop_table('iphistoryplus');
	}

	$query = $db->simple_select('settinggroups', 'gid', "name='iphistoryplus'");
	while($gid = $db->fetch_field($query, 'gid'))
	{
		$db->delete_query('settings', "gid='".(int)$gid."'");
	}
	$db->delete_query('settinggroups', "name='iphistoryplus'");
	$db->delete_query('settings', "name LIKE 'iphistoryplus\\_%'");
	$db->delete_query('tasks', "file='iphistoryplus'");
	rebuild_settings();
}

function iphistoryplus_activate()
{
	global $db, $mybb;

	$db->update_query('tasks', array('enabled' => 1), "file='iphistoryplus'");

	if(!empty($mybb->settings['iphistoryplus_autowipe']))
	{
		iphistoryplus_scrub_users(iphistoryplus_get_shielded_uids());
	}
}

function iphistoryplus_deactivate()
{
	global $db;
	$db->update_query('tasks', array('enabled' => 0), "file='iphistoryplus'");
}

/* ------------------------------------------------------------------------ */
/* Helpers                                                                  */
/* ------------------------------------------------------------------------ */

/**
 * Parse a comma separated list into unique positive integers.
 */
function iphistoryplus_int_list($csv)
{
	$out = array();
	foreach(explode(',', (string)$csv) as $part)
	{
		$part = (int)trim($part);
		if($part > 0)
		{
			$out[$part] = $part;
		}
	}
	return array_values($out);
}

/**
 * Is this user (array with uid, usergroup, additionalgroups) shielded?
 */
function iphistoryplus_is_shielded($user)
{
	global $mybb;

	if(empty($user['uid']) || !isset($mybb->settings['iphistoryplus_exempt_groups']))
	{
		return false;
	}

	if(in_array((int)$user['uid'], iphistoryplus_int_list($mybb->settings['iphistoryplus_exempt_uids']), true))
	{
		return true;
	}

	$groups = trim((string)$mybb->settings['iphistoryplus_exempt_groups']);
	if($groups === '')
	{
		return false;
	}
	if($groups === '-1') // "All groups"
	{
		return true;
	}

	$user_groups = iphistoryplus_int_list($user['usergroup'].','.(isset($user['additionalgroups']) ? $user['additionalgroups'] : ''));
	return (bool)array_intersect(iphistoryplus_int_list($groups), $user_groups);
}

/**
 * Fetch the minimal user row needed for the shield check.
 */
function iphistoryplus_fetch_user($uid)
{
	global $db;

	$uid = (int)$uid;
	if($uid <= 0)
	{
		return null;
	}
	$query = $db->simple_select('users', 'uid, usergroup, additionalgroups, loginkey', "uid='{$uid}'", array('limit' => 1));
	$user = $db->fetch_array($query);
	return $user ? $user : null;
}

/**
 * Work out (from cookies) who is making this request. This runs from the
 * get_ip hook, i.e. BEFORE MyBB creates the session and writes the IP, so we
 * cannot rely on $mybb->user yet. The login key is verified, so a forged
 * cookie can't be used to hide one's IP.
 */
function iphistoryplus_identify_request_user()
{
	global $mybb, $db;

	if(defined('IN_ADMINCP'))
	{
		// In the ACP the identity comes from the admin session only.
		if(empty($mybb->cookies['adminsid']) || !is_string($mybb->cookies['adminsid']))
		{
			return null;
		}
		$query = $db->simple_select('adminsessions', 'uid, loginkey', "sid='".$db->escape_string($mybb->cookies['adminsid'])."'", array('limit' => 1));
		$admin_session = $db->fetch_array($query);
		if(!$admin_session)
		{
			return null;
		}
		$user = iphistoryplus_fetch_user($admin_session['uid']);
		if($user && (string)$user['loginkey'] !== '' && hash_equals((string)$user['loginkey'], (string)$admin_session['loginkey']))
		{
			return $user;
		}
		return null;
	}

	if(empty($mybb->cookies['mybbuser']) || !is_string($mybb->cookies['mybbuser']))
	{
		return null;
	}
	$parts = explode('_', $mybb->cookies['mybbuser'], 2);
	if(count($parts) != 2 || !ctype_digit($parts[0]) || $parts[1] === '')
	{
		return null;
	}
	$user = iphistoryplus_fetch_user($parts[0]);
	if($user && (string)$user['loginkey'] !== '' && hash_equals((string)$user['loginkey'], (string)$parts[1]))
	{
		return $user;
	}
	return null;
}

/**
 * Is the current request made by a shielded user? Cached per request.
 * Pass true to force the state (used right after a successful login).
 */
function iphistoryplus_request_shielded($force = null)
{
	static $shielded = null;

	if($force !== null)
	{
		$shielded = (bool)$force;
		return $shielded;
	}

	if($shielded === null)
	{
		$shielded = false; // set first: prevents re-entry while we query
		$user = iphistoryplus_identify_request_user();
		$shielded = $user ? iphistoryplus_is_shielded($user) : false;
	}

	return $shielded;
}

/**
 * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/).
 */
function iphistoryplus_cloudflare_ranges()
{
	return array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
		'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
		'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);
}

/**
 * Does $ip fall inside the CIDR $range? Works for IPv4 and IPv6.
 */
function iphistoryplus_ip_in_cidr($ip, $range)
{
	list($subnet, $bits) = explode('/', $range, 2);
	$ip_bin = @inet_pton($ip);
	$net_bin = @inet_pton($subnet);
	if($ip_bin === false || $net_bin === false || strlen($ip_bin) != strlen($net_bin))
	{
		return false;
	}
	$bits = (int)$bits;
	$full_bytes = intdiv($bits, 8);
	if($full_bytes && substr($ip_bin, 0, $full_bytes) !== substr($net_bin, 0, $full_bytes))
	{
		return false;
	}
	$rest = $bits % 8;
	if($rest)
	{
		$mask = (0xFF << (8 - $rest)) & 0xFF;
		if((ord($ip_bin[$full_bytes]) & $mask) !== (ord($net_bin[$full_bytes]) & $mask))
		{
			return false;
		}
	}
	return true;
}

function iphistoryplus_is_cloudflare($ip)
{
	foreach(iphistoryplus_cloudflare_ranges() as $range)
	{
		if(iphistoryplus_ip_in_cidr($ip, $range))
		{
			return true;
		}
	}
	return false;
}

/**
 * IDs of every user currently covered by the privacy shield.
 */
function iphistoryplus_get_shielded_uids()
{
	global $db, $mybb;

	if(!isset($mybb->settings['iphistoryplus_exempt_groups']))
	{
		return array();
	}

	$uids = array();

	$listed = iphistoryplus_int_list($mybb->settings['iphistoryplus_exempt_uids']);
	if($listed)
	{
		$query = $db->simple_select('users', 'uid', 'uid IN ('.implode(',', $listed).')');
		while($uid = $db->fetch_field($query, 'uid'))
		{
			$uids[(int)$uid] = (int)$uid;
		}
	}

	$groups_setting = trim((string)$mybb->settings['iphistoryplus_exempt_groups']);
	$where = '';
	if($groups_setting === '-1')
	{
		$where = '1=1';
	}
	elseif($groups_setting !== '')
	{
		$groups = iphistoryplus_int_list($groups_setting);
		if($groups)
		{
			$conditions = array('usergroup IN ('.implode(',', $groups).')');
			foreach($groups as $gid)
			{
				if($db->type == 'pgsql' || $db->type == 'sqlite')
				{
					$conditions[] = "(','||additionalgroups||',') LIKE '%,{$gid},%'";
				}
				else
				{
					$conditions[] = "CONCAT(',',additionalgroups,',') LIKE '%,{$gid},%'";
				}
			}
			$where = implode(' OR ', $conditions);
		}
	}

	if($where !== '')
	{
		$query = $db->simple_select('users', 'uid', $where);
		while($uid = $db->fetch_field($query, 'uid'))
		{
			$uids[(int)$uid] = (int)$uid;
		}
	}

	return array_values($uids);
}

/**
 * The tables/columns where MyBB 1.8 stores a user's IP address, and the
 * column identifying which user the IP belongs to.
 */
function iphistoryplus_ip_columns()
{
	return array(
		array('users',           array('regip', 'lastip'), 'uid'),
		array('posts',           array('ipaddress'),       'uid'),
		array('privatemessages', array('ipaddress'),       'fromid'),
		array('threadratings',   array('ipaddress'),       'uid'),
		array('pollvotes',       array('ipaddress'),       'uid'),
		array('searchlog',       array('ipaddress'),       'uid'),
		array('adminlog',        array('ipaddress'),       'uid'),
		array('moderatorlog',    array('ipaddress'),       'uid'),
		array('maillogs',        array('ipaddress'),       'fromuid'),
		array('sessions',        array('ip'),              'uid'),
		array('adminsessions',   array('ip'),              'uid'),
	);
}

/**
 * Overwrite every stored IP address of the given users with 0.0.0.0 and
 * delete their IP history. Returns the number of users processed.
 */
function iphistoryplus_scrub_users($uids)
{
	global $db, $plugins;

	$clean = array();
	foreach((array)$uids as $uid)
	{
		$uid = (int)$uid;
		if($uid > 0)
		{
			$clean[$uid] = $uid;
		}
	}
	if(!$clean)
	{
		return 0;
	}

	$anon = $db->escape_binary(my_inet_pton(IPHISTORYPLUS_ANON_IP));

	foreach(array_chunk(array_values($clean), 500) as $chunk)
	{
		$in = implode(',', $chunk);
		foreach(iphistoryplus_ip_columns() as $target)
		{
			list($table, $columns, $owner) = $target;
			if(!$db->table_exists($table))
			{
				continue;
			}
			$set = array();
			foreach($columns as $column)
			{
				$set[$column] = $anon;
			}
			$db->update_query($table, $set, "{$owner} IN ({$in})");
		}

		if($db->table_exists('iphistoryplus'))
		{
			$db->delete_query('iphistoryplus', "uid IN ({$in})");
		}
	}

	$args = array('uids' => array_values($clean));
	$plugins->run_hooks('iphistoryplus_scrub_users', $args); // let other plugins clean their own tables

	return count($clean);
}

/* ------------------------------------------------------------------------ */
/* Runtime hooks                                                            */
/* ------------------------------------------------------------------------ */

/**
 * Hook: get_ip. Every IP MyBB stores comes from get_ip() (the session class
 * caches its result as $session->ipaddress / packedip), so this is the one
 * place where the real IP of shielded users can be kept out.
 */
function iphistoryplus_get_ip(&$args)
{
	global $mybb;

	if(!isset($mybb->settings['iphistoryplus_exempt_groups']))
	{
		return; // activated but not installed
	}

	if(!empty($mybb->settings['iphistoryplus_cloudflare']) && !empty($_SERVER['HTTP_CF_CONNECTING_IP']))
	{
		$cf_ip = strtolower(trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']));
		if(filter_var($cf_ip, FILTER_VALIDATE_IP) &&
			(empty($mybb->settings['iphistoryplus_cloudflare_verify']) || iphistoryplus_is_cloudflare((string)$_SERVER['REMOTE_ADDR'])))
		{
			$args['ip'] = $cf_ip;
		}
	}

	if(iphistoryplus_request_shielded())
	{
		$args['ip'] = IPHISTORYPLUS_ANON_IP;
	}
}

/**
 * Shield the session for the rest of this request and remove the real IP
 * that MyBB stored while the user was still a guest.
 */
function iphistoryplus_shield_after_login($uid)
{
	global $db, $session;

	iphistoryplus_request_shielded(true);

	$anon_packed = my_inet_pton(IPHISTORYPLUS_ANON_IP);
	if(isset($session) && is_object($session))
	{
		$session->ipaddress = IPHISTORYPLUS_ANON_IP;
		$session->packedip = $anon_packed;
	}

	$anon = $db->escape_binary($anon_packed);
	$db->update_query('users', array('lastip' => $anon), "uid='".(int)$uid."'");
	$where = "uid='".(int)$uid."'";
	if(isset($session) && is_object($session) && !empty($session->sid))
	{
		$where .= " OR sid='".$db->escape_string($session->sid)."'";
	}
	$db->update_query('sessions', array('ip' => $anon), $where);
}

/**
 * Hook: datahandler_login_complete_end (front-end login).
 */
function iphistoryplus_frontend_login($handler)
{
	if(empty($handler->login_data['uid']))
	{
		return;
	}
	$user = iphistoryplus_fetch_user($handler->login_data['uid']);
	if($user && iphistoryplus_is_shielded($user))
	{
		iphistoryplus_shield_after_login($user['uid']);
	}
}

/**
 * Hook: admin_login_success. Runs before the admin session row is created,
 * so the admin session is stored with 0.0.0.0.
 */
function iphistoryplus_admin_login()
{
	global $mybb;

	if(!empty($mybb->user['uid']) && iphistoryplus_is_shielded($mybb->user))
	{
		iphistoryplus_request_shielded(true);
	}
}

/**
 * Hook: global_end. Record IP history for logged-in, non-shielded members.
 */
function iphistoryplus_log_visit()
{
	global $mybb, $db, $session;

	if(empty($mybb->settings['iphistoryplus_enabled']) || empty($mybb->user['uid']))
	{
		return;
	}
	if(iphistoryplus_request_shielded() || iphistoryplus_is_shielded($mybb->user))
	{
		return;
	}

	$ip = (isset($session) && !empty($session->ipaddress)) ? $session->ipaddress : get_ip();
	$packed = my_inet_pton($ip);
	if($packed === false || $ip === IPHISTORYPLUS_ANON_IP)
	{
		return;
	}

	$useragent = isset($_SERVER['HTTP_USER_AGENT']) ? my_substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 200) : '';

	$page = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '';
	$page = preg_replace('#([?&])(my_post_key|logoutkey|code|token)=[^&]*&?#i', '$1', $page);
	$page = rtrim($page, '?&');
	$page = my_substr($page, 0, 255);

	$uid = (int)$mybb->user['uid'];

	$query = $db->simple_select('iphistoryplus', 'id, ip, useragent', "uid='{$uid}'", array(
		'order_by'  => 'id',
		'order_dir' => 'DESC',
		'limit'     => 1,
	));
	$last = $db->fetch_array($query);

	$same = false;
	if($last)
	{
		$same = ($db->unescape_binary($last['ip']) === $packed);
		if($same && $mybb->settings['iphistoryplus_mode'] == 'ipua')
		{
			$same = ((string)$last['useragent'] === $useragent);
		}
	}

	if($same)
	{
		$db->write_query("UPDATE ".TABLE_PREFIX."iphistoryplus SET hits=hits+1, lastseen='".TIME_NOW."' WHERE id='".(int)$last['id']."'");
	}
	else
	{
		$db->insert_query('iphistoryplus', array(
			'uid'       => $uid,
			'ip'        => $db->escape_binary($packed),
			'useragent' => $db->escape_string($useragent),
			'page'      => $db->escape_string($page),
			'hits'      => 1,
			'firstseen' => TIME_NOW,
			'lastseen'  => TIME_NOW,
		));
	}
}

/**
 * Hook: datahandler_user_delete_end. Drop history of deleted users.
 */
function iphistoryplus_user_delete($handler)
{
	global $db;

	$uids = iphistoryplus_int_list(is_array($handler->delete_uids) ? implode(',', $handler->delete_uids) : $handler->delete_uids);
	if($uids && $db->table_exists('iphistoryplus'))
	{
		$db->delete_query('iphistoryplus', 'uid IN ('.implode(',', $uids).')');
	}
}

/* ------------------------------------------------------------------------ */
/* ACP integration                                                          */
/* ------------------------------------------------------------------------ */

function iphistoryplus_load_admin_lang()
{
	global $lang;
	$lang->load('iphistoryplus', false, true); // so the Administrator Log can describe our actions
}

function iphistoryplus_admin_action_handler(&$actions)
{
	$actions['iphistoryplus'] = array('active' => 'iphistoryplus', 'file' => 'iphistoryplus.php');
}

function iphistoryplus_admin_menu(&$sub_menu)
{
	global $lang;
	$lang->load('iphistoryplus', false, true);

	$sub_menu['75'] = array(
		'id'    => 'iphistoryplus',
		'title' => isset($lang->iphistoryplus_menu) ? $lang->iphistoryplus_menu : 'IP History Logs',
		'link'  => 'index.php?module=tools-iphistoryplus',
	);
}

function iphistoryplus_admin_permissions(&$permissions)
{
	global $lang;
	$lang->load('iphistoryplus', false, true);

	$permissions['iphistoryplus'] = isset($lang->iphistoryplus_permission) ? $lang->iphistoryplus_permission : 'Can view and manage IP history logs?';
}

/**
 * Hook: admin_config_settings_change_commit. Wipe immediately after the
 * shield settings are saved, so newly added users are cleaned at once.
 */
function iphistoryplus_settings_saved()
{
	global $mybb, $db;

	// Only react when our own settings group was saved.
	$input = $mybb->get_input('upsetting', MyBB::INPUT_ARRAY);
	if(!isset($input['iphistoryplus_exempt_groups']) && !isset($input['iphistoryplus_exempt_uids']) && !isset($input['iphistoryplus_autowipe']))
	{
		return;
	}

	// Read the just-saved values straight from the DB.
	$query = $db->simple_select('settings', 'name, value', "name IN ('iphistoryplus_autowipe','iphistoryplus_exempt_groups','iphistoryplus_exempt_uids')");
	$fresh = array();
	while($row = $db->fetch_array($query))
	{
		$fresh[$row['name']] = $row['value'];
	}
	if(empty($fresh['iphistoryplus_autowipe']))
	{
		return;
	}

	$backup = $mybb->settings;
	$mybb->settings = array_merge($mybb->settings, $fresh);
	iphistoryplus_scrub_users(iphistoryplus_get_shielded_uids());
	$mybb->settings = $backup;
}
