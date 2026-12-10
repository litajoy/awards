<?php

namespace MemberAwards\Admin\Controller;

use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;

class UserAward extends AbstractController
{
	protected function preDispatchController($action, ParameterBag $params)
	{
		// Admins who can manage trophies can also manage awards, without an extra permission to tick.
		$visitor = \XF::visitor();
		if (!$visitor->hasAdminPermission('memberAwards') && !$visitor->hasAdminPermission('trophy'))
		{
			throw $this->exception($this->noPermission());
		}
	}

	public function actionIndex()
	{
		$page = $this->filterPage();
		$perPage = 50;

		$filters = $this->filter([
			'award_id' => 'uint',
			'username' => 'str',
			'status' => 'str',
		]);

		$finder = $this->finder('MemberAwards:UserAward')
			->with(['Award', 'User'])
			->setDefaultOrder('given_date', 'DESC')
			->limitByPage($page, $perPage);

		if ($filters['award_id'])
		{
			$finder->where('award_id', $filters['award_id']);
		}

		$filterUser = null;
		if ($filters['username'] !== '')
		{
			$filterUser = $this->em()->findOne('XF:User', ['username' => $filters['username']]);
			$finder->where('user_id', $filterUser ? $filterUser->user_id : -1);
		}

		if ($filters['status'] === 'active')
		{
			$finder->activeOnly();
		}
		else if ($filters['status'] === 'expired')
		{
			$finder->whereOr(
				['is_active', 0],
				[['expiry_date', '>', 0], ['expiry_date', '<=', \XF::$time]]
			);
		}

		$linkFilters = array_filter($filters);

		return $this->view('MemberAwards:UserAward\Listing', 'ma_grant_list', [
			'userAwards' => $finder->fetch(),
			'total' => $finder->total(),
			'page' => $page,
			'perPage' => $perPage,
			'filters' => $filters,
			'linkFilters' => $linkFilters,
			'awards' => $this->getAwardRepo()->findAwardsForList()->fetch(),
		]);
	}

	public function actionAdd()
	{
		$username = $this->filter('username', 'str');
		if (!$username && ($userId = $this->filter('user_id', 'uint')))
		{
			$user = $this->em()->find('XF:User', $userId);
			$username = $user ? $user->username : '';
		}

		return $this->view('MemberAwards:UserAward\Add', 'ma_grant_edit', [
			'awards' => $this->getAwardRepo()->findAwardsForList(true)->fetch(),
			'awardId' => $this->filter('award_id', 'uint'),
			'username' => $username,
		]);
	}

	public function actionSave()
	{
		$this->assertPostOnly();

		$input = $this->filter([
			'username' => 'str',
			'award_id' => 'uint',
			'reason' => 'str',
			'expiry_mode' => 'str',
			'expiry_days' => 'uint',
			'expiry_date' => 'datetime',
			'send_alert' => 'bool',
		]);

		/** @var \XF\Entity\User $user */
		$user = $this->em()->findOne('XF:User', ['username' => $input['username']]);
		if (!$user)
		{
			return $this->error(\XF::phrase('requested_user_not_found'));
		}

		/** @var \MemberAwards\Entity\Award $award */
		$award = $this->assertRecordExists('MemberAwards:Award', $input['award_id'], null, 'ma_requested_award_not_found');

		/** @var \MemberAwards\Service\UserAward\Granter $granter */
		$granter = $this->service('MemberAwards:UserAward\Granter', $award, $user);
		$granter->setReason($input['reason']);
		$granter->setExpiryFromInput($input['expiry_mode'], $input['expiry_days'], $input['expiry_date']);
		$granter->setSendAlert($input['send_alert']);

		if (!$granter->validate($errors))
		{
			return $this->error($errors);
		}
		$granter->save();

		return $this->redirect($this->buildLink('member-award-grants'), \XF::phrase('ma_award_granted'));
	}

	public function actionDelete(ParameterBag $params)
	{
		/** @var \MemberAwards\Entity\UserAward $userAward */
		$userAward = $this->assertRecordExists('MemberAwards:UserAward', $params->user_award_id, ['Award', 'User']);

		$title = ($userAward->Award ? $userAward->Award->title : '') . ' - ' . ($userAward->User ? $userAward->User->username : '');

		/** @var \XF\ControllerPlugin\Delete $plugin */
		$plugin = $this->plugin('XF:Delete');
		return $plugin->actionDelete(
			$userAward,
			$this->buildLink('member-award-grants/delete', $userAward),
			null,
			$this->buildLink('member-award-grants'),
			$title
		);
	}

	/**
	 * @return \MemberAwards\Repository\Award
	 */
	protected function getAwardRepo()
	{
		return $this->repository('MemberAwards:Award');
	}
}
