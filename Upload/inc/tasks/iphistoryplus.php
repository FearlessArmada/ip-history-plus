<?php
/**
 * IP History Logs + Privacy Shield — scheduled task.
 * Prunes old IP history rows and wipes stored IPs of shielded users.
 */

if(!defined('IN_MYBB'))
{
	die('Direct initialization of this file is not allowed.');
}

function task_iphistoryplus($task)
{
	global $mybb, $db, $lang;

	$lang->load('iphistoryplus', true, true);

	if(!function_exists('iphistoryplus_scrub_users'))
	{
		add_task_log($task, isset($lang->iphistoryplus_task_inactive) ? $lang->iphistoryplus_task_inactive : 'Plugin is not active; nothing done.');
		return;
	}

	$pruned = 0;
	$days = isset($mybb->settings['iphistoryplus_prune_days']) ? (int)$mybb->settings['iphistoryplus_prune_days'] : 0;
	if($days > 0)
	{
		$cut = TIME_NOW - ($days * 86400);
		$db->delete_query('iphistoryplus', "lastseen < '{$cut}'");
		$pruned = (int)$db->affected_rows();
	}

	$wiped = 0;
	if(!empty($mybb->settings['iphistoryplus_autowipe']))
	{
		$wiped = iphistoryplus_scrub_users(iphistoryplus_get_shielded_uids());
	}

	$message = isset($lang->iphistoryplus_task_ran)
		? $lang->sprintf($lang->iphistoryplus_task_ran, $pruned, $wiped)
		: "Pruned {$pruned} IP history rows; wiped stored IPs of {$wiped} shielded users.";
	add_task_log($task, $message);
}
