<?php

namespace MemberAwards\Pub\Controller;

use XF\Mvc\ParameterBag;
use XF\Pub\Controller\AbstractController;

class Award extends AbstractController
{
	protected function preDispatchController($action, ParameterBag $params)
	{
		/** @var \MemberAwards\XF\Entity\User $visitor */
		$visitor = \XF::visitor();
		if (!$visitor->canViewMaAwards())
		{
			throw $this->exception($this->noPermission());
		}
	}

	public function actionIndex(ParameterBag $params)
	{
		if ($params->award_id)
		{
			return $this->rerouteController(__CLASS__, 'view', $params);
		}

		$repo = $this->getAwardRepo();
		$recentLimit = max(1, intval($this->options()->maRecentLimit));

		return $this->view('MemberAwards:Award\Index', 'ma_awards_index', [
			'awards' => $repo->findAwardsForList(true)->fetch(),
			'holderCounts' => $repo->getActiveHolderCounts(),
			'recent' => $repo->findRecentAwards()->limit($recentLimit)->fetch(),
		]);
	}

	public function actionView(ParameterBag $params)
	{
		/** @var \MemberAwards\Entity\Award $award */
		$award = $this->assertRecordExists('MemberAwards:Award', $params->award_id, null, 'ma_requested_award_not_found');
		if (!$award->active)
		{
			return $this->notFound(\XF::phrase('ma_requested_award_not_found'));
		}

		$page = $this->filterPage($params->page);
		$perPage = 30;

		$finder = $this->getAwardRepo()->findHoldersOfAward($award->award_id)->limitByPage($page, $perPage);
		$total = $finder->total();

		$this->assertValidPage($page, $perPage, $total, 'awards', $award);
		$this->assertCanonicalUrl($this->buildLink('awards', $award, ['page' => $page > 1 ? $page : null]));

		return $this->view('MemberAwards:Award\View', 'ma_award_view', [
			'award' => $award,
			'holders' => $finder->fetch(),
			'total' => $total,
			'page' => $page,
			'perPage' => $perPage,
		]);
	}

	public static function getActivityDetails(array $activities)
	{
		return \XF::phrase('ma_viewing_member_awards');
	}

	/**
	 * @return \MemberAwards\Repository\Award
	 */
	protected function getAwardRepo()
	{
		return $this->repository('MemberAwards:Award');
	}
}
