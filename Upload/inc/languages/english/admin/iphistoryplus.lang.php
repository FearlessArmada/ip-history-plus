<?php
/**
 * IP History Logs + Privacy Shield — Admin CP language strings.
 */

$l['iphistoryplus_desc'] = 'Logs every IP / user-agent change of your members and keeps the IP addresses of selected users or groups (e.g. admins) out of the database entirely.';
$l['iphistoryplus_menu'] = 'IP History Logs';
$l['iphistoryplus_permission'] = 'Can view and manage IP history logs?';

$l['iphistoryplus_tab_logs'] = 'IP History';
$l['iphistoryplus_tab_logs_desc'] = 'Every IP address (and user agent) your members have browsed with. Filter by user, IP (wildcards like 192.168.* or CIDR like 10.0.0.0/8 work), user agent or page.';
$l['iphistoryplus_tab_shield'] = 'Privacy Shield';
$l['iphistoryplus_tab_shield_desc'] = 'Users whose IP address is never stored. MyBB records 0.0.0.0 for them everywhere instead.';
$l['iphistoryplus_tab_purge'] = 'Purge History';
$l['iphistoryplus_tab_purge_desc'] = 'Delete the IP history of a single user or of everyone.';

$l['iphistoryplus_username'] = 'Username';
$l['iphistoryplus_uid'] = 'User ID';
$l['iphistoryplus_ip'] = 'IP Address';
$l['iphistoryplus_ip_desc'] = 'A full IP, a wildcard (e.g. 203.0.113.*) or a CIDR range (e.g. 203.0.113.0/24).';
$l['iphistoryplus_useragent'] = 'User Agent';
$l['iphistoryplus_page'] = 'Page';
$l['iphistoryplus_hits'] = 'Hits';
$l['iphistoryplus_firstseen'] = 'First Seen';
$l['iphistoryplus_lastseen'] = 'Last Seen';
$l['iphistoryplus_lastip'] = 'Stored Last IP';
$l['iphistoryplus_regip'] = 'Stored Registration IP';
$l['iphistoryplus_options'] = 'Options';
$l['iphistoryplus_delete'] = 'Delete';
$l['iphistoryplus_contains'] = 'Contains this text.';
$l['iphistoryplus_sortby'] = 'Sort By';
$l['iphistoryplus_perpage'] = 'Results Per Page';
$l['iphistoryplus_asc_order'] = 'Ascending';
$l['iphistoryplus_desc_order'] = 'Descending';
$l['iphistoryplus_filter'] = 'Filter IP History';
$l['iphistoryplus_filter_button'] = 'Filter';
$l['iphistoryplus_filter_ip'] = 'Show everyone who used this IP';
$l['iphistoryplus_only_this_user'] = 'Only this user';
$l['iphistoryplus_lookup'] = 'IP info';
$l['iphistoryplus_deleted_user'] = 'Deleted user (#{1})';
$l['iphistoryplus_table_title'] = 'IP History ({1} entries)';
$l['iphistoryplus_no_logs'] = 'No IP history entries match.';

$l['iphistoryplus_invalid_user'] = 'That user could not be found.';
$l['iphistoryplus_invalid_ip'] = 'That IP address or range is not valid.';

$l['iphistoryplus_confirm_delete'] = 'Delete this IP history entry?';
$l['iphistoryplus_deleted'] = 'The IP history entry was deleted.';

$l['iphistoryplus_purge_user'] = 'Purge a User\'s IP History';
$l['iphistoryplus_purge_user_desc'] = 'All IP history entries of this user are deleted.';
$l['iphistoryplus_purge_user_button'] = 'Purge User';
$l['iphistoryplus_confirm_purge_user'] = 'Delete all IP history of this user? This cannot be undone.';
$l['iphistoryplus_purged_user'] = 'The user\'s IP history was purged.';
$l['iphistoryplus_purge_all'] = 'Purge All IP History';
$l['iphistoryplus_purge_all_desc'] = 'Deletes every entry in the IP history log. Core MyBB IP data (posts, registration IPs and so on) is not touched.';
$l['iphistoryplus_purge_all_button'] = 'Purge Everything';
$l['iphistoryplus_confirm_purge_all'] = 'Delete the ENTIRE IP history log? This cannot be undone.';
$l['iphistoryplus_purged_all'] = 'All IP history was purged.';

$l['iphistoryplus_shielded_users'] = 'Shielded Users';
$l['iphistoryplus_shield_intro'] = '<strong>{1}</strong> user(s) are currently shielded. Choose groups and user IDs in the <a href="{2}">plugin settings</a>. Their stored IPs should all read 0.0.0.0; if one does not, click "Wipe now".';
$l['iphistoryplus_no_shielded'] = 'No users are shielded. Choose usergroups or user IDs in the plugin settings.';
$l['iphistoryplus_wipe_button'] = 'Wipe Stored IPs of Shielded Users Now';
$l['iphistoryplus_confirm_wipe'] = 'Every IP address stored for the shielded users (registration/last IP, posts, private messages, sessions, admin sessions, admin and moderator logs, mail logs, search logs, thread ratings, poll votes) will be replaced with 0.0.0.0, and their IP history will be deleted. This cannot be undone. Continue?';
$l['iphistoryplus_wiped'] = 'Stored IP addresses of {1} shielded user(s) were wiped.';

// Admin log entries (admin_log_tools_iphistoryplus_<action>)
$l['admin_log_tools_iphistoryplus_delete'] = 'Deleted IP history entry #{1}';
$l['admin_log_tools_iphistoryplus_purge'] = 'Purged IP history of {1}';
$l['admin_log_tools_iphistoryplus_wipe'] = 'Wiped stored IP addresses of {1} shielded user(s)';
