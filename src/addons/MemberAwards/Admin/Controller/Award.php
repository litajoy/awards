<?php

namespace MemberAwards\Admin\Controller;

use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;

class Award extends AbstractController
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
		$repo = $this->getAwardRepo();

		return $this->view('MemberAwards:Award\Listing', 'ma_award_list', [
			'awards' => $repo->findAwardsForList()->fetch(),
			'holderCounts' => $repo->getActiveHolderCounts(),
		]);
	}

	protected function awardAddEdit(\MemberAwards\Entity\Award $award)
	{
		return $this->view('MemberAwards:Award\Edit', 'ma_award_edit', [
			'award' => $award,
		]);
	}

	public function actionAdd()
	{
		/** @var \MemberAwards\Entity\Award $award */
		$award = $this->em()->create('MemberAwards:Award');
		return $this->awardAddEdit($award);
	}

	public function actionEdit(ParameterBag $params)
	{
		return $this->awardAddEdit($this->assertAwardExists($params->award_id));
	}

	protected function awardSaveProcess(\MemberAwards\Entity\Award $award)
	{
		$form = $this->formAction();

		$input = $this->filter([
			'title' => 'str',
			'description' => 'str',
			'icon_type' => 'str',
			'points' => 'int',
			'award_type' => 'str',
			'default_duration_days' => 'uint',
			'display_order' => 'uint',
			'active' => 'bool',
		]);
		$input['icon_value'] = $input['icon_type'] === 'image'
			? $this->filter('icon_image', 'str')
			: $this->filter('icon_fa', 'str');

		$form->basicEntitySave($award, $input);

		return $form;
	}

	public function actionSave(ParameterBag $params)
	{
		$this->assertPostOnly();

		if ($params->award_id)
		{
			$award = $this->assertAwardExists($params->award_id);
		}
		else
		{
			$award = $this->em()->create('MemberAwards:Award');
		}

		$this->awardSaveProcess($award)->run();

		return $this->redirect($this->buildLink('member-awards') . $this->buildLinkHash($award->award_id));
	}

	public function actionDelete(ParameterBag $params)
	{
		$award = $this->assertAwardExists($params->award_id);

		/** @var \XF\ControllerPlugin\Delete $plugin */
		$plugin = $this->plugin('XF:Delete');
		return $plugin->actionDelete(
			$award,
			$this->buildLink('member-awards/delete', $award),
			$this->buildLink('member-awards/edit', $award),
			$this->buildLink('member-awards'),
			$award->title
		);
	}

	public function actionToggle()
	{
		/** @var \XF\ControllerPlugin\Toggle $plugin */
		$plugin = $this->plugin('XF:Toggle');
		return $plugin->actionToggle('MemberAwards:Award', 'active');
	}

	public function actionRebuildCaches()
	{
		if ($this->isPost())
		{
			$this->getAwardRepo()->rebuildAwardCache();
			$this->app->jobManager()->enqueueUnique('maUserAwardCache', 'MemberAwards:UserAwardCache', [], true);
			return $this->redirect($this->buildLink('tools/run-job', null, [
				'only' => 'maUserAwardCache',
				'_xfRedirect' => $this->buildLink('member-awards'),
			]));
		}

		return $this->view('MemberAwards:Award\Rebuild', 'ma_award_rebuild');
	}

	/**
	 * @return \MemberAwards\Entity\Award
	 */
	protected function assertAwardExists($id, $with = null, $phraseKey = null)
	{
		return $this->assertRecordExists('MemberAwards:Award', $id, $with, $phraseKey ?: 'ma_requested_award_not_found');
	}

	/**
	 * @return \MemberAwards\Repository\Award
	 */
	protected function getAwardRepo()
	{
		return $this->repository('MemberAwards:Award');
	}
}
