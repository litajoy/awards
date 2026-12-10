<?php

namespace MemberAwards\XF\Entity;

class User extends XFCP_User
{
	/**
	 * Displayable awards grouped per award: [['award' => [...], 'count' => n, 'given_date' => t, 'expiry_date' => t], ...]
	 */
	public function getMaAwards()
	{
		if (!$this->user_id)
		{
			return [];
		}

		/** @var \MemberAwards\Repository\Award $repo */
		$repo = $this->repository('MemberAwards:Award');
		return $repo->getDisplayAwardsFromCache($this->ma_award_cache);
	}

	public function getMaAwardPoints()
	{
		$points = 0;
		foreach ($this->ma_awards AS $entry)
		{
			$points += $entry['award']['points'] * $entry['count'];
		}
		return $points;
	}

	public function canGrantMaAwards()
	{
		return $this->user_id && $this->hasPermission('memberAwards', 'grant');
	}

	public function canViewMaAwards()
	{
		return $this->hasPermission('memberAwards', 'view');
	}
}
