<?php

namespace MemberAwards\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

/**
 * COLUMNS
 * @property int|null $user_award_id
 * @property int $award_id
 * @property int $user_id
 * @property int $given_by_user_id
 * @property string $given_by_username
 * @property int $given_date
 * @property int $expiry_date
 * @property string $reason
 * @property string $source
 * @property bool $is_active
 *
 * GETTERS
 * @property bool $is_expired
 *
 * RELATIONS
 * @property \MemberAwards\Entity\Award $Award
 * @property \XF\Entity\User $User
 * @property \XF\Entity\User $GivenBy
 */
class UserAward extends Entity
{
	public function getIsExpired()
	{
		return !$this->is_active || ($this->expiry_date && $this->expiry_date <= \XF::$time);
	}

	public function canView(&$error = null)
	{
		$visitor = \XF::visitor();
		if ($visitor->user_id && $visitor->user_id == $this->user_id)
		{
			return true;
		}
		return $visitor->hasPermission('memberAwards', 'view');
	}

	public function canRevoke(&$error = null)
	{
		return \XF::visitor()->hasPermission('memberAwards', 'grant');
	}

	protected function _postSave()
	{
		if ($this->isInsert() || $this->isChanged(['is_active', 'expiry_date', 'user_id', 'award_id']))
		{
			$repo = $this->getAwardRepo();
			$repo->rebuildUserAwardCache($this->user_id);
			if ($this->isChanged('user_id') && $this->getExistingValue('user_id'))
			{
				$repo->rebuildUserAwardCache($this->getExistingValue('user_id'));
			}
		}
	}

	protected function _postDelete()
	{
		$this->getAwardRepo()->rebuildUserAwardCache($this->user_id);
		$this->db()->delete('xf_user_alert', 'content_type = ? AND content_id = ?', ['ma_user_award', $this->user_award_id]);
	}

	public static function getStructure(Structure $structure)
	{
		$structure->table = 'xf_ma_user_award';
		$structure->shortName = 'MemberAwards:UserAward';
		$structure->contentType = 'ma_user_award';
		$structure->primaryKey = 'user_award_id';
		$structure->columns = [
			'user_award_id' => ['type' => self::UINT, 'autoIncrement' => true, 'nullable' => true],
			'award_id' => ['type' => self::UINT, 'required' => true],
			'user_id' => ['type' => self::UINT, 'required' => true],
			'given_by_user_id' => ['type' => self::UINT, 'default' => 0],
			'given_by_username' => ['type' => self::STR, 'maxLength' => 50, 'default' => ''],
			'given_date' => ['type' => self::UINT, 'default' => \XF::$time],
			'expiry_date' => ['type' => self::UINT, 'default' => 0],
			'reason' => ['type' => self::STR, 'default' => ''],
			'source' => ['type' => self::BINARY, 'maxLength' => 25, 'default' => 'manual'],
			'is_active' => ['type' => self::BOOL, 'default' => true],
		];
		$structure->getters = [
			'is_expired' => true,
		];
		$structure->relations = [
			'Award' => [
				'entity' => 'MemberAwards:Award',
				'type' => self::TO_ONE,
				'conditions' => 'award_id',
				'primary' => true,
			],
			'User' => [
				'entity' => 'XF:User',
				'type' => self::TO_ONE,
				'conditions' => 'user_id',
				'primary' => true,
			],
			'GivenBy' => [
				'entity' => 'XF:User',
				'type' => self::TO_ONE,
				'conditions' => [['user_id', '=', '$given_by_user_id']],
				'primary' => true,
			],
		];
		$structure->defaultWith = ['Award'];

		return $structure;
	}

	/**
	 * @return \MemberAwards\Repository\Award
	 */
	protected function getAwardRepo()
	{
		return $this->repository('MemberAwards:Award');
	}
}
