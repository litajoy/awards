<?php

namespace MemberAwards\Finder;

use XF\Mvc\Entity\Finder;

class UserAward extends Finder
{
	/**
	 * Only grants that are currently displayed (not revoked/expired).
	 */
	public function activeOnly()
	{
		$this->where('is_active', 1);
		$this->whereOr(
			['expiry_date', '=', 0],
			['expiry_date', '>', \XF::$time]
		);
		return $this;
	}

	public function forUser($userId)
	{
		$this->where('user_id', $userId);
		return $this;
	}

	public function forAward($awardId)
	{
		$this->where('award_id', $awardId);
		return $this;
	}

	public function newestFirst()
	{
		$this->setDefaultOrder('given_date', 'DESC');
		return $this;
	}
}
