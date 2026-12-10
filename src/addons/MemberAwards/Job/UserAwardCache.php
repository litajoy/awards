<?php

namespace MemberAwards\Job;

use XF\Job\AbstractJob;

/**
 * Rebuilds xf_user.ma_award_cache. Pass 'user_ids' to limit to specific users,
 * otherwise every user with at least one grant is processed.
 */
class UserAwardCache extends AbstractJob
{
	protected $defaultData = [
		'user_ids' => null,
		'position' => 0,
		'batch' => 250,
	];

	public function run($maxRunTime)
	{
		$start = microtime(true);
		$db = $this->app->db();

		if (is_array($this->data['user_ids']))
		{
			$ids = array_slice($this->data['user_ids'], $this->data['position'], $this->data['batch']);
		}
		else
		{
			$ids = $db->fetchAllColumn($db->limit('
				SELECT DISTINCT user_id FROM xf_ma_user_award WHERE user_id > ? ORDER BY user_id
			', $this->data['batch']), $this->data['position']);
		}

		if (!$ids)
		{
			return $this->complete();
		}

		/** @var \MemberAwards\Repository\Award $repo */
		$repo = $this->app->repository('MemberAwards:Award');

		foreach ($ids AS $userId)
		{
			$repo->rebuildUserAwardCache($userId);

			if (is_array($this->data['user_ids']))
			{
				$this->data['position']++;
			}
			else
			{
				$this->data['position'] = $userId;
			}

			if ($maxRunTime && microtime(true) - $start >= $maxRunTime)
			{
				break;
			}
		}

		return $this->resume();
	}

	public function getStatusMessage()
	{
		return sprintf('%s... (%d)', \XF::phrase('ma_rebuilding_member_awards'), $this->data['position']);
	}

	public function canCancel()
	{
		return true;
	}

	public function canTriggerByChoice()
	{
		return true;
	}
}
