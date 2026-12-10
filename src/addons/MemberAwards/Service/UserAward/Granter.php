<?php

namespace MemberAwards\Service\UserAward;

use MemberAwards\Entity\Award;
use XF\Entity\User;
use XF\Service\AbstractService;
use XF\Service\ValidateAndSavableTrait;

class Granter extends AbstractService
{
	use ValidateAndSavableTrait;

	/** @var Award */
	protected $award;

	/** @var User */
	protected $user;

	/** @var User */
	protected $grantedBy;

	protected $reason = '';

	/** @var int|null null = use the award default */
	protected $expiryDate = null;

	protected $expiryError = null;

	protected $source = 'manual';

	protected $sendAlert = true;

	public function __construct(\XF\App $app, Award $award, User $user)
	{
		parent::__construct($app);
		$this->award = $award;
		$this->user = $user;
		$this->grantedBy = \XF::visitor();
	}

	public function setGrantedBy(User $user)
	{
		$this->grantedBy = $user;
	}

	public function setReason($reason)
	{
		$this->reason = trim(strval($reason));
	}

	public function setSource($source)
	{
		$this->source = $source;
	}

	public function setSendAlert($sendAlert)
	{
		$this->sendAlert = (bool)$sendAlert;
	}

	public function setExpiryDate($timestamp)
	{
		$this->expiryDate = $timestamp === null ? null : intval($timestamp);
	}

	/**
	 * @param string $mode default|never|days|date
	 * @param int $days
	 * @param int $dateTimestamp start of the chosen day (from the 'datetime' input filter)
	 */
	public function setExpiryFromInput($mode, $days, $dateTimestamp)
	{
		$this->expiryError = null;

		switch ($mode)
		{
			case 'never':
				$this->expiryDate = 0;
				break;

			case 'days':
				$days = intval($days);
				if ($days < 1)
				{
					$this->expiryError = \XF::phrase('ma_please_enter_number_of_days');
					return;
				}
				$this->expiryDate = \XF::$time + $days * 86400;
				break;

			case 'date':
				$dateTimestamp = intval($dateTimestamp);
				if (!$dateTimestamp)
				{
					$this->expiryError = \XF::phrase('ma_please_enter_expiry_date');
					return;
				}
				// Expire at the end of the chosen day.
				$this->expiryDate = $dateTimestamp + 86399;
				break;

			default:
				$this->expiryDate = null;
		}
	}

	protected function resolveExpiryDate()
	{
		return $this->expiryDate === null ? $this->award->getDefaultExpiryDate() : $this->expiryDate;
	}

	protected function _validate()
	{
		$errors = [];

		if (!$this->user->user_id)
		{
			$errors['user'] = \XF::phrase('requested_user_not_found');
		}

		if (!$this->award->award_id || !$this->award->active)
		{
			$errors['award'] = \XF::phrase('ma_requested_award_not_found');
		}

		if ($this->expiryError)
		{
			$errors['expiry'] = $this->expiryError;
		}
		else
		{
			$expiry = $this->resolveExpiryDate();
			if ($expiry === null)
			{
				$errors['expiry'] = \XF::phrase('ma_award_has_no_default_duration');
			}
			else if ($expiry && $expiry <= \XF::$time)
			{
				$errors['expiry'] = \XF::phrase('ma_expiry_must_be_in_future');
			}
		}

		return $errors;
	}

	/**
	 * @return \MemberAwards\Entity\UserAward
	 */
	protected function _save()
	{
		/** @var \MemberAwards\Entity\UserAward $userAward */
		$userAward = $this->em()->create('MemberAwards:UserAward');
		$userAward->bulkSet([
			'award_id' => $this->award->award_id,
			'user_id' => $this->user->user_id,
			'given_by_user_id' => $this->grantedBy->user_id,
			'given_by_username' => $this->grantedBy->username ?: '',
			'given_date' => \XF::$time,
			'expiry_date' => $this->resolveExpiryDate(),
			'reason' => $this->reason,
			'source' => $this->source,
			'is_active' => true,
		]);
		$userAward->save();

		if ($this->sendAlert)
		{
			$this->sendAlert($userAward);
		}

		return $userAward;
	}

	protected function sendAlert(\MemberAwards\Entity\UserAward $userAward)
	{
		/** @var \XF\Repository\UserAlert $alertRepo */
		$alertRepo = $this->repository('XF:UserAlert');
		$alertRepo->alert(
			$this->user,
			$this->grantedBy->user_id,
			$this->grantedBy->username ?: '',
			'ma_user_award',
			$userAward->user_award_id,
			'award',
			['award_title' => $this->award->title]
		);
	}
}
