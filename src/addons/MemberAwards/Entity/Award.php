<?php

namespace MemberAwards\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

/**
 * COLUMNS
 * @property int|null $award_id
 * @property string $title
 * @property string $description
 * @property string $icon_type
 * @property string $icon_value
 * @property int $points
 * @property string $award_type
 * @property int $default_duration_days
 * @property int $display_order
 * @property bool $active
 * @property bool $allow_nominations
 */
class Award extends Entity
{
	public function isExpiring()
	{
		return $this->award_type === 'expiring';
	}

	/**
	 * Default expiry timestamp for a new grant made now (0 = never expires, null = must be chosen per grant).
	 */
	public function getDefaultExpiryDate()
	{
		if (!$this->isExpiring())
		{
			return 0;
		}
		if ($this->default_duration_days > 0)
		{
			return \XF::$time + $this->default_duration_days * 86400;
		}
		return null;
	}

	public function canView()
	{
		return \XF::visitor()->hasPermission('memberAwards', 'view');
	}

	public function toCacheArray()
	{
		return [
			'award_id' => $this->award_id,
			'title' => $this->title,
			'description' => $this->description,
			'icon_type' => $this->icon_type,
			'icon_value' => $this->icon_value,
			'points' => $this->points,
			'award_type' => $this->award_type,
			'display_order' => $this->display_order,
			'active' => $this->active,
		];
	}

	protected function verifyIconValue(&$value)
	{
		$value = trim($value);
		if ($value === '')
		{
			$this->error(\XF::phrase('ma_please_enter_valid_icon'), 'icon_value');
			return false;
		}
		return true;
	}

	protected function _preSave()
	{
		// A Media Gallery page link (index.php?media/name.123/) shows a web page, not the picture: point at the image itself.
		if ($this->icon_type === 'image' && preg_match('#media/[^/?&]+\.\d+/?$#', $this->icon_value))
		{
			$this->icon_value = rtrim($this->icon_value, '/') . '/full';
		}

		if ($this->icon_type === 'fa' && !preg_match('/^[a-z0-9 \-]+$/i', $this->icon_value))
		{
			$this->error(\XF::phrase('ma_please_enter_valid_icon'), 'icon_value');
		}
	}

	protected function _postSave()
	{
		$this->getAwardRepo()->rebuildAwardCache();
	}

	protected function _postDelete()
	{
		$db = $this->db();
		$userAwardIds = $db->fetchAllColumn('SELECT user_award_id FROM xf_ma_user_award WHERE award_id = ?', $this->award_id);
		$userIds = $db->fetchAllColumn('SELECT DISTINCT user_id FROM xf_ma_user_award WHERE award_id = ?', $this->award_id);

		$db->delete('xf_ma_user_award', 'award_id = ?', $this->award_id);

		if ($userAwardIds)
		{
			$db->delete('xf_user_alert', 'content_type = ? AND content_id IN (' . $db->quote($userAwardIds) . ')', 'ma_user_award');
		}

		$this->getAwardRepo()->rebuildAwardCache();

		foreach (['png', 'jpg', 'jpeg', 'gif', 'webp'] AS $ext)
		{
			\XF\Util\File::deleteFromAbstractedPath('data://ma_awards/' . $this->award_id . '.' . $ext);
		}

		if ($userIds)
		{
			\XF::app()->jobManager()->enqueue('MemberAwards:UserAwardCache', ['user_ids' => $userIds]);
		}
	}

	public static function getStructure(Structure $structure)
	{
		$structure->table = 'xf_ma_award';
		$structure->shortName = 'MemberAwards:Award';
		$structure->primaryKey = 'award_id';
		$structure->columns = [
			'award_id' => ['type' => self::UINT, 'autoIncrement' => true, 'nullable' => true],
			'title' => ['type' => self::STR, 'maxLength' => 100, 'required' => 'please_enter_valid_title'],
			'description' => ['type' => self::STR, 'default' => ''],
			'icon_type' => ['type' => self::STR, 'default' => 'fa', 'allowedValues' => ['fa', 'image']],
			'icon_value' => ['type' => self::STR, 'maxLength' => 250, 'default' => 'fa-trophy'],
			'points' => ['type' => self::INT, 'default' => 0],
			'award_type' => ['type' => self::STR, 'default' => 'permanent', 'allowedValues' => ['permanent', 'expiring']],
			'default_duration_days' => ['type' => self::UINT, 'default' => 0],
			'display_order' => ['type' => self::UINT, 'default' => 10],
			'active' => ['type' => self::BOOL, 'default' => true],
			'allow_nominations' => ['type' => self::BOOL, 'default' => false],
		];
		$structure->getters = [];
		$structure->relations = [];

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
