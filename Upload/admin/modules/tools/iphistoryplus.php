<?php
/**
 * IP History Logs + Privacy Shield — ACP page (Tools & Maintenance -> Logs).
 */

if(!defined('IN_MYBB'))
{
	die('Direct initialization of this file is not allowed.');
}

if(!function_exists('iphistoryplus_scrub_users'))
{
	flash_message('The IP History Logs + Privacy Shield plugin is not activated.', 'error');
	admin_redirect('index.php?module=config-plugins');
}

$lang->load('iphistoryplus', false, true);

$base_url = 'index.php?module=tools-iphistoryplus';

$page->add_breadcrumb_item($lang->iphistoryplus_menu, $base_url);

$sub_tabs = array(
	'logs' => array(
		'title'       => $lang->iphistoryplus_tab_logs,
		'link'        => $base_url,
		'description' => $lang->iphistoryplus_tab_logs_desc,
	),
	'shield' => array(
		'title'       => $lang->iphistoryplus_tab_shield,
		'link'        => $base_url.'&amp;action=shield',
		'description' => $lang->iphistoryplus_tab_shield_desc,
	),
	'purge' => array(
		'title'       => $lang->iphistoryplus_tab_purge,
		'link'        => $base_url.'&amp;action=purge',
		'description' => $lang->iphistoryplus_tab_purge_desc,
	),
);

$plugins->run_hooks('admin_tools_iphistoryplus_begin');

/* ------------------------------------------------------------------------ */
/* Delete a single row                                                      */
/* ------------------------------------------------------------------------ */
if($mybb->input['action'] == 'delete')
{
	$id = $mybb->get_input('id', MyBB::INPUT_INT);

	if($mybb->get_input('no'))
	{
		admin_redirect($base_url);
	}

	if($mybb->request_method == 'post')
	{
		$db->delete_query('iphistoryplus', "id='{$id}'");
		log_admin_action($id);
		flash_message($lang->iphistoryplus_deleted, 'success');
		admin_redirect($base_url);
	}

	$page->output_confirm_action($base_url.'&amp;action=delete&amp;id='.$id, $lang->iphistoryplus_confirm_delete);
}

/* ------------------------------------------------------------------------ */
/* Purge one user's history or everything                                   */
/* ------------------------------------------------------------------------ */
if($mybb->input['action'] == 'purge')
{
	if($mybb->request_method == 'post')
	{
		if($mybb->get_input('no'))
		{
			admin_redirect($base_url);
		}

		$scope = $mybb->get_input('scope');
		if($scope == 'all')
		{
			$db->delete_query('iphistoryplus');
			log_admin_action('everyone');
			flash_message($lang->iphistoryplus_purged_all, 'success');
			admin_redirect($base_url);
		}

		$uid = $mybb->get_input('uid', MyBB::INPUT_INT);
		$username = trim($mybb->get_input('username'));
		if(!$uid && $username !== '')
		{
			$user = get_user_by_username($username);
			$uid = !empty($user['uid']) ? (int)$user['uid'] : 0;
		}
		if(!$uid)
		{
			flash_message($lang->iphistoryplus_invalid_user, 'error');
			admin_redirect($base_url.'&action=purge');
		}

		$db->delete_query('iphistoryplus', "uid='{$uid}'");
		log_admin_action('user #'.$uid);
		flash_message($lang->iphistoryplus_purged_user, 'success');
		admin_redirect($base_url);
	}

	$page->add_breadcrumb_item($lang->iphistoryplus_tab_purge);
	$page->output_header($lang->iphistoryplus_tab_purge);
	$page->output_nav_tabs($sub_tabs, 'purge');

	$form = new Form($base_url.'&amp;action=purge', 'post');
	$form_container = new FormContainer($lang->iphistoryplus_purge_user);
	$form_container->output_row($lang->iphistoryplus_username, $lang->iphistoryplus_purge_user_desc, $form->generate_text_box('username', $mybb->get_input('username'), array('id' => 'username')), 'username');
	$form_container->end();
	echo $form->generate_hidden_field('scope', 'user');
	$buttons = array($form->generate_submit_button($lang->iphistoryplus_purge_user_button, array('onclick' => "return confirm('".addslashes($lang->iphistoryplus_confirm_purge_user)."');")));
	$form->output_submit_wrapper($buttons);
	$form->end();

	echo '<br />';

	$form = new Form($base_url.'&amp;action=purge', 'post');
	$form_container = new FormContainer($lang->iphistoryplus_purge_all);
	$form_container->output_row($lang->iphistoryplus_purge_all, $lang->iphistoryplus_purge_all_desc, '');
	$form_container->end();
	echo $form->generate_hidden_field('scope', 'all');
	$buttons = array($form->generate_submit_button($lang->iphistoryplus_purge_all_button, array('onclick' => "return confirm('".addslashes($lang->iphistoryplus_confirm_purge_all)."');")));
	$form->output_submit_wrapper($buttons);
	$form->end();

	$page->output_footer();
}

/* ------------------------------------------------------------------------ */
/* Privacy shield overview + wipe now                                       */
/* ------------------------------------------------------------------------ */
if($mybb->input['action'] == 'wipe')
{
	if($mybb->get_input('no'))
	{
		admin_redirect($base_url.'&action=shield');
	}

	if($mybb->request_method == 'post')
	{
		$count = iphistoryplus_scrub_users(iphistoryplus_get_shielded_uids());
		log_admin_action($count);
		flash_message($lang->sprintf($lang->iphistoryplus_wiped, $count), 'success');
		admin_redirect($base_url.'&action=shield');
	}

	$page->output_confirm_action($base_url.'&amp;action=wipe', $lang->iphistoryplus_confirm_wipe);
}

if($mybb->input['action'] == 'shield')
{
	$page->add_breadcrumb_item($lang->iphistoryplus_tab_shield);
	$page->output_header($lang->iphistoryplus_tab_shield);
	$page->output_nav_tabs($sub_tabs, 'shield');

	$uids = iphistoryplus_get_shielded_uids();

	$gid = 0;
	$query = $db->simple_select('settinggroups', 'gid', "name='iphistoryplus'", array('limit' => 1));
	$gid = (int)$db->fetch_field($query, 'gid');

	echo '<p>'.$lang->sprintf($lang->iphistoryplus_shield_intro, count($uids), 'index.php?module=config-settings&amp;action=change&amp;gid='.$gid).'</p>';

	$table = new Table;
	$table->construct_header($lang->iphistoryplus_username);
	$table->construct_header($lang->iphistoryplus_uid, array('class' => 'align_center', 'width' => '10%'));
	$table->construct_header($lang->iphistoryplus_lastip, array('class' => 'align_center', 'width' => '20%'));
	$table->construct_header($lang->iphistoryplus_regip, array('class' => 'align_center', 'width' => '20%'));

	if($uids)
	{
		$shown = array_slice($uids, 0, 200);
		$query = $db->simple_select('users', 'uid, username, usergroup, displaygroup, regip, lastip', 'uid IN ('.implode(',', $shown).')', array('order_by' => 'username'));
		while($user = $db->fetch_array($query))
		{
			$name = format_name(htmlspecialchars_uni($user['username']), $user['usergroup'], $user['displaygroup']);
			$table->construct_cell(build_profile_link($name, $user['uid'], '_blank'));
			$table->construct_cell((int)$user['uid'], array('class' => 'align_center'));
			$table->construct_cell(htmlspecialchars_uni((string)my_inet_ntop($db->unescape_binary($user['lastip']))), array('class' => 'align_center'));
			$table->construct_cell(htmlspecialchars_uni((string)my_inet_ntop($db->unescape_binary($user['regip']))), array('class' => 'align_center'));
			$table->construct_row();
		}
	}
	else
	{
		$table->construct_cell($lang->iphistoryplus_no_shielded, array('colspan' => 4));
		$table->construct_row();
	}
	$table->output($lang->iphistoryplus_shielded_users);

	$form = new Form($base_url.'&amp;action=wipe', 'post');
	$buttons = array($form->generate_submit_button($lang->iphistoryplus_wipe_button, array('onclick' => "return confirm('".addslashes($lang->iphistoryplus_confirm_wipe)."');")));
	$form->output_submit_wrapper($buttons);
	$form->end();

	$page->output_footer();
}

/* ------------------------------------------------------------------------ */
/* Log listing                                                              */
/* ------------------------------------------------------------------------ */
if(!$mybb->input['action'])
{
	$page->output_header($lang->iphistoryplus_menu);
	$page->output_nav_tabs($sub_tabs, 'logs');

	$where = array();
	$errors = array();

	// Filters
	$f_username  = trim($mybb->get_input('username'));
	$f_uid       = $mybb->get_input('uid', MyBB::INPUT_INT);
	$f_ip        = trim($mybb->get_input('ip'));
	$f_useragent = trim($mybb->get_input('useragent'));
	$f_page      = trim($mybb->get_input('pageurl'));

	if($f_username !== '' && !$f_uid)
	{
		$user = get_user_by_username($f_username);
		if(!empty($user['uid']))
		{
			$f_uid = (int)$user['uid'];
		}
		else
		{
			$errors[] = $lang->iphistoryplus_invalid_user;
			$where[] = '1=0';
		}
	}
	if($f_uid)
	{
		$where[] = "h.uid='{$f_uid}'";
	}
	if($f_ip !== '')
	{
		$range = fetch_ip_range($f_ip);
		if($range === false)
		{
			$errors[] = $lang->iphistoryplus_invalid_ip;
			$where[] = '1=0';
		}
		elseif(is_array($range))
		{
			$where[] = 'h.ip BETWEEN '.$db->escape_binary($range[0]).' AND '.$db->escape_binary($range[1]);
		}
		else
		{
			$where[] = 'h.ip='.$db->escape_binary($range);
		}
	}
	if($f_useragent !== '')
	{
		$where[] = "h.useragent LIKE '%".$db->escape_string_like($f_useragent)."%'";
	}
	if($f_page !== '')
	{
		$where[] = "h.page LIKE '%".$db->escape_string_like($f_page)."%'";
	}
	$where_sql = $where ? 'WHERE '.implode(' AND ', $where) : '';

	$sort_fields = array('lastseen' => 'h.lastseen', 'firstseen' => 'h.firstseen', 'hits' => 'h.hits', 'username' => 'u.username', 'ip' => 'h.ip');
	$sortby = $mybb->get_input('sortby');
	if(!isset($sort_fields[$sortby]))
	{
		$sortby = 'lastseen';
	}
	$order = $mybb->get_input('order') == 'asc' ? 'asc' : 'desc';

	$perpage = $mybb->get_input('perpage', MyBB::INPUT_INT);
	if($perpage < 1 || $perpage > 500)
	{
		$perpage = 50;
	}

	$query = $db->query("SELECT COUNT(h.id) AS total FROM ".TABLE_PREFIX."iphistoryplus h LEFT JOIN ".TABLE_PREFIX."users u ON (u.uid=h.uid) {$where_sql}");
	$total = (int)$db->fetch_field($query, 'total');

	$pagenum = $mybb->get_input('page', MyBB::INPUT_INT);
	$pages = max(1, (int)ceil($total / $perpage));
	if($pagenum < 1 || $pagenum > $pages)
	{
		$pagenum = 1;
	}
	$start = ($pagenum - 1) * $perpage;

	if($errors)
	{
		$page->output_inline_error($errors);
	}

	$table = new Table;
	$table->construct_header($lang->iphistoryplus_username, array('width' => '13%'));
	$table->construct_header($lang->iphistoryplus_ip, array('class' => 'align_center', 'width' => '13%'));
	$table->construct_header($lang->iphistoryplus_useragent);
	$table->construct_header($lang->iphistoryplus_page, array('width' => '17%'));
	$table->construct_header($lang->iphistoryplus_hits, array('class' => 'align_center', 'width' => '6%'));
	$table->construct_header($lang->iphistoryplus_firstseen, array('class' => 'align_center', 'width' => '11%'));
	$table->construct_header($lang->iphistoryplus_lastseen, array('class' => 'align_center', 'width' => '11%'));
	$table->construct_header($lang->iphistoryplus_options, array('class' => 'align_center', 'width' => '6%'));

	$query = $db->query("
		SELECT h.*, u.username, u.usergroup, u.displaygroup
		FROM ".TABLE_PREFIX."iphistoryplus h
		LEFT JOIN ".TABLE_PREFIX."users u ON (u.uid=h.uid)
		{$where_sql}
		ORDER BY {$sort_fields[$sortby]} {$order}, h.id {$order}
		LIMIT {$start}, {$perpage}
	");

	while($row = $db->fetch_array($query))
	{
		$ip = (string)my_inet_ntop($db->unescape_binary($row['ip']));
		$ip_html = htmlspecialchars_uni($ip);

		if($row['username'] !== null && $row['username'] !== '')
		{
			$name = format_name(htmlspecialchars_uni($row['username']), $row['usergroup'], $row['displaygroup']);
			$user_cell = build_profile_link($name, $row['uid'], '_blank')
				.'<br /><small><a href="'.$base_url.'&amp;uid='.(int)$row['uid'].'">'.$lang->iphistoryplus_only_this_user.'</a></small>';
		}
		else
		{
			$user_cell = $lang->sprintf($lang->iphistoryplus_deleted_user, (int)$row['uid']);
		}

		$ip_cell = '<a href="'.$base_url.'&amp;ip='.urlencode($ip).'" title="'.$lang->iphistoryplus_filter_ip.'">'.$ip_html.'</a>'
			.'<br /><small><a href="index.php?module=user-users&amp;action=iplookup&amp;ipaddress='.urlencode($ip).'" onclick="MyBB.popupWindow(this.href, null, true); return false;">'.$lang->iphistoryplus_lookup.'</a></small>';

		$table->construct_cell($user_cell);
		$table->construct_cell($ip_cell, array('class' => 'align_center'));
		$table->construct_cell('<small>'.htmlspecialchars_uni($row['useragent']).'</small>');
		$table->construct_cell('<small>'.htmlspecialchars_uni($row['page']).'</small>');
		$table->construct_cell(my_number_format($row['hits']), array('class' => 'align_center'));
		$table->construct_cell(my_date('relative', $row['firstseen']), array('class' => 'align_center'));
		$table->construct_cell(my_date('relative', $row['lastseen']), array('class' => 'align_center'));
		$table->construct_cell('<a href="'.$base_url.'&amp;action=delete&amp;id='.(int)$row['id'].'&amp;my_post_key='.$mybb->post_code.'" onclick="return AdminCP.deleteConfirmation(this, \''.addslashes($lang->iphistoryplus_confirm_delete).'\')">'.$lang->iphistoryplus_delete.'</a>', array('class' => 'align_center'));
		$table->construct_row();
	}

	if($table->num_rows() == 0)
	{
		$table->construct_cell($lang->iphistoryplus_no_logs, array('colspan' => 8));
		$table->construct_row();
	}

	$table->output($lang->sprintf($lang->iphistoryplus_table_title, my_number_format($total)));

	$url = $base_url
		.'&amp;username='.urlencode($f_username)
		.'&amp;uid='.($f_uid ? $f_uid : '')
		.'&amp;ip='.urlencode($f_ip)
		.'&amp;useragent='.urlencode($f_useragent)
		.'&amp;pageurl='.urlencode($f_page)
		.'&amp;sortby='.$sortby.'&amp;order='.$order.'&amp;perpage='.$perpage;

	if($total > $perpage)
	{
		echo draw_admin_pagination($pagenum, $perpage, $total, $url).'<br />';
	}

	// Filter form
	$form = new Form($base_url, 'get');
	echo $form->generate_hidden_field('module', 'tools-iphistoryplus');
	$form_container = new FormContainer($lang->iphistoryplus_filter);
	$form_container->output_row($lang->iphistoryplus_username, '', $form->generate_text_box('username', $f_username, array('id' => 'username')), 'username');
	$form_container->output_row($lang->iphistoryplus_ip, $lang->iphistoryplus_ip_desc, $form->generate_text_box('ip', $f_ip, array('id' => 'ip')), 'ip');
	$form_container->output_row($lang->iphistoryplus_useragent, $lang->iphistoryplus_contains, $form->generate_text_box('useragent', $f_useragent, array('id' => 'useragent')), 'useragent');
	$form_container->output_row($lang->iphistoryplus_page, $lang->iphistoryplus_contains, $form->generate_text_box('pageurl', $f_page, array('id' => 'pageurl')), 'pageurl');
	$sort_options = array(
		'lastseen'  => $lang->iphistoryplus_lastseen,
		'firstseen' => $lang->iphistoryplus_firstseen,
		'hits'      => $lang->iphistoryplus_hits,
		'username'  => $lang->iphistoryplus_username,
		'ip'        => $lang->iphistoryplus_ip,
	);
	$order_options = array('desc' => $lang->iphistoryplus_desc_order, 'asc' => $lang->iphistoryplus_asc_order);
	$form_container->output_row($lang->iphistoryplus_sortby,  '', $form->generate_select_box('sortby', $sort_options, $sortby).' '.$form->generate_select_box('order', $order_options, $order));
	$form_container->output_row($lang->iphistoryplus_perpage, '', $form->generate_numeric_field('perpage', $perpage, array('min' => 1, 'max' => 500)));
	$form_container->end();
	$form->output_submit_wrapper(array($form->generate_submit_button($lang->iphistoryplus_filter_button)));
	$form->end();

	$page->output_footer();
}
