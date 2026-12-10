<?php

namespace MemberAwards\XF\Pub\Controller;

use XF\Mvc\ParameterBag;

class Member extends XFCP_Member
{
	public function actionMaAwards(ParameterBag $params)
	{
		$user = $this->assertViewableUser($params->user_id);

		/** @var \MemberAwards\XF\Entity\User $visitor */
		$visitor = \XF::visitor();
		if (!$visitor->canViewMaAwards())
		{
			return $this->noPermission();
		}

		$canGrant = $visitor->canGrantMaAwards();

		/** @var \MemberAwards\Repository\Award $repo */
		$repo = $this->repository('MemberAwards:Award');
		$userAwards = $repo->findUserAwardsForUser($user->user_id, $canGrant)
			->with('GivenBy')
			->fetch();

		return $this->view('MemberAwards:Member\Awards', 'ma_member_awards', [
			'user' => $user,
			'userAwards' => $userAwards,
			'canGrant' => $canGrant,
		]);
	}

	public function actionMaGrantAward(ParameterBag $params)
	{
		$user = $this->assertViewableUser($params->user_id);

		/** @var \MemberAwards\XF\Entity\User $visitor */
		$visitor = \XF::visitor();
		if (!$visitor->canGrantMaAwards())
		{
			return $this->noPermission();
		}

		/** @var \MemberAwards\Repository\Award $repo */
		$repo = $this->repository('MemberAwards:Award');

		if ($this->isPost())
		{
			$input = $this->filter([
				'award_id' => 'uint',
				'reason' => 'str',
				'expiry_mode' => 'str',
				'expiry_days' => 'uint',
				'expiry_date' => 'datetime',
			]);

			/** @var \MemberAwards\Entity\Award $award */
			$award = $this->assertRecordExists('MemberAwards:Award', $input['award_id'], null, 'ma_requested_award_not_found');

			/** @var \MemberAwards\Service\UserAward\Granter $granter */
			$granter = $this->service('MemberAwards:UserAward\Granter', $award, $user);
			$granter->setReason($input['reason']);
			$granter->setExpiryFromInput($input['expiry_mode'], $input['expiry_days'], $input['expiry_date']);

			if (!$granter->validate($errors))
			{
				return $this->error($errors);
			}
			$granter->save();

			return $this->redirect(
				$this->buildLink('members', $user) . '#ma-awards',
				\XF::phrase('ma_award_granted')
			);
		}

		$awards = $repo->findAwardsForList(true)->fetch();
		if (!$awards->count())
		{
			return $this->error(\XF::phrase('ma_no_awards_have_been_created_yet'));
		}

		return $this->view('MemberAwards:Member\GrantAward', 'ma_grant_award', [
			'user' => $user,
			'awards' => $awards,
		]);
	}
}
