<?php

namespace MemberAwards\Pub\Controller;

use XF\Mvc\ParameterBag;
use XF\Pub\Controller\AbstractController;

class UserAward extends AbstractController
{
	public function actionIndex(ParameterBag $params)
	{
		$userAward = $this->assertUserAwardExists($params->user_award_id);
		return $this->redirectPermanently($this->buildLink('awards', $userAward->Award));
	}

	public function actionRevoke(ParameterBag $params)
	{
		$userAward = $this->assertUserAwardExists($params->user_award_id);
		if (!$userAward->canRevoke())
		{
			return $this->noPermission();
		}

		$user = $userAward->User;
		$returnUrl = $user ? $this->buildLink('members', $user) . '#ma-awards' : $this->buildLink('awards');

		/** @var \XF\ControllerPlugin\Delete $plugin */
		$plugin = $this->plugin('XF:Delete');
		return $plugin->actionDelete(
			$userAward,
			$this->buildLink('award-grants/revoke', $userAward),
			$returnUrl,
			$returnUrl,
			$userAward->Award->title . ($user ? ' - ' . $user->username : '')
		);
	}

	/**
	 * @return \MemberAwards\Entity\UserAward
	 */
	protected function assertUserAwardExists($id)
	{
		/** @var \MemberAwards\Entity\UserAward $userAward */
		$userAward = $this->assertRecordExists('MemberAwards:UserAward', $id, ['Award', 'User'], 'ma_requested_award_not_found');
		if (!$userAward->canView())
		{
			throw $this->exception($this->noPermission());
		}
		return $userAward;
	}
}
