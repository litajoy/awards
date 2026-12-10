<?php

namespace MemberAwards\Repository;

use XF\Mvc\Entity\Repository;

class Award extends Repository
{
	/**
	 * @return \MemberAwards\Finder\Award
	 */
	public function findAwardsForList($activeOnly = false)
	{
		/** @var \MemberAwards\Finder\Award $finder */
		$finder = $this->finder('MemberAwards:Award')->inDisplayOrder();
		if ($activeOnly)
		{
			$finder->activeOnly();
		}
		return $finder;
	}

	/**
	 * @return \MemberAwards\Finder\UserAward
	 */
	public function findUserAwardsForUser($userId, $includeExpired = false)
	{
		/** @var \MemberAwards\Finder\UserAward $finder */
		$finder = $this->finder('MemberAwards:UserAward')
			->forUser($userId)
			->with('Award', true)
			->newestFirst();

		if (!$includeExpired)
		{
			$finder->activeOnly()->where('Award.active', 1);
		}
		return $finder;
	}

	/**
	 * @return \MemberAwards\Finder\UserAward
	 */
	public function findRecentAwards()
	{
		/** @var \MemberAwards\Finder\UserAward $finder */
		$finder = $this->finder('MemberAwards:UserAward')
			->activeOnly()
			->with(['Award', 'User'], true)
			->where('Award.active', 1)
			->newestFirst();
		return $finder;
	}

	/**
	 * @return \MemberAwards\Finder\UserAward
	 */
	public function findHoldersOfAward($awardId)
	{
		/** @var \MemberAwards\Finder\UserAward $finder */
		$finder = $this->finder('MemberAwards:UserAward')
			->forAward($awardId)
			->activeOnly()
			->with('User', true)
			->newestFirst();
		return $finder;
	}

	/**
	 * Number of distinct members currently holding each award.
	 *
	 * @return array [award_id => count]
	 */
	public function getActiveHolderCounts()
	{
		return $this->db()->fetchPairs('
			SELECT award_id, COUNT(DISTINCT user_id)
			FROM xf_ma_user_award
			WHERE is_active = 1 AND (expiry_date = 0 OR expiry_date > ?)
			GROUP BY award_id
		', \XF::$time);
	}

	// ############################## CACHES ##############################

	public function getAwardCache()
	{
		$cache = \XF::registry()->get('maAwards');
		if (!is_array($cache))
		{
			$cache = $this->rebuildAwardCache();
		}
		return $cache;
	}

	public function rebuildAwardCache()
	{
		$cache = [];
		foreach ($this->findAwardsForList()->fetch() AS $award)
		{
			/** @var \MemberAwards\Entity\Award $award */
			$cache[$award->award_id] = $award->toCacheArray();
		}

		\XF::registry()->set('maAwards', $cache);
		return $cache;
	}

	/**
	 * Stores the user's currently displayable grants on xf_user.ma_award_cache so postbits need no extra queries.
	 */
	public function rebuildUserAwardCache($userId)
	{
		$userId = intval($userId);
		if (!$userId)
		{
			return [];
		}

		$rows = $this->db()->fetchAll('
			SELECT user_award_id, award_id, given_date, expiry_date
			FROM xf_ma_user_award
			WHERE user_id = ?
				AND is_active = 1
				AND (expiry_date = 0 OR expiry_date > ?)
			ORDER BY given_date DESC
		', [$userId, \XF::$time]);

		$cache = [];
		foreach ($rows AS $row)
		{
			$cache[] = [
				'user_award_id' => intval($row['user_award_id']),
				'award_id' => intval($row['award_id']),
				'given_date' => intval($row['given_date']),
				'expiry_date' => intval($row['expiry_date']),
			];
		}

		$this->db()->update('xf_user', [
			'ma_award_cache' => $cache ? json_encode($cache) : null,
		], 'user_id = ?', $userId);

		return $cache;
	}

	/**
	 * Turns a user's raw cache into display data, grouped per award (repeat wins are counted) and sorted
	 * by award display order. Expired grants and disabled/deleted awards are dropped here as well, so
	 * nothing expired shows even before the cron runs.
	 */
	public function getDisplayAwardsFromCache($userCache)
	{
		if (!is_array($userCache) || !$userCache)
		{
			return [];
		}

		$awards = $this->getAwardCache();
		$now = \XF::$time;
		$grouped = [];

		foreach ($userCache AS $entry)
		{
			$awardId = $entry['award_id'] ?? 0;
			if (empty($awards[$awardId]) || empty($awards[$awardId]['active']))
			{
				continue;
			}
			if (!empty($entry['expiry_date']) && $entry['expiry_date'] <= $now)
			{
				continue;
			}

			if (!isset($grouped[$awardId]))
			{
				$grouped[$awardId] = [
					'award' => $awards[$awardId],
					'count' => 0,
					'given_date' => $entry['given_date'],
					'expiry_date' => $entry['expiry_date'],
				];
			}
			$grouped[$awardId]['count']++;
			$grouped[$awardId]['given_date'] = max($grouped[$awardId]['given_date'], $entry['given_date']);
			if (!$entry['expiry_date'] || !$grouped[$awardId]['expiry_date'])
			{
				$grouped[$awardId]['expiry_date'] = 0;
			}
			else
			{
				$grouped[$awardId]['expiry_date'] = max($grouped[$awardId]['expiry_date'], $entry['expiry_date']);
			}
		}

		uasort($grouped, function ($a, $b)
		{
			if ($a['award']['display_order'] == $b['award']['display_order'])
			{
				return $b['given_date'] <=> $a['given_date'];
			}
			return $a['award']['display_order'] <=> $b['award']['display_order'];
		});

		return array_values($grouped);
	}

	/**
	 * Marks expired grants inactive and refreshes affected users' caches. Called by cron.
	 */
	public function processExpiredAwards($limit = 1000)
	{
		$db = $this->db();
		$expired = $db->fetchPairs('
			SELECT user_award_id, user_id
			FROM xf_ma_user_award
			WHERE is_active = 1 AND expiry_date > 0 AND expiry_date <= ?
			LIMIT ' . intval($limit) . '
		', \XF::$time);

		if (!$expired)
		{
			return 0;
		}

		$db->update('xf_ma_user_award', ['is_active' => 0],
			'user_award_id IN (' . $db->quote(array_keys($expired)) . ')'
		);

		foreach (array_unique($expired) AS $userId)
		{
			$this->rebuildUserAwardCache($userId);
		}

		return count($expired);
	}
}
