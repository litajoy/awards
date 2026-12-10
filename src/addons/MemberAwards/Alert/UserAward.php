<?php

namespace MemberAwards\Alert;

use XF\Alert\AbstractHandler;
use XF\Mvc\Entity\Entity;

class UserAward extends AbstractHandler
{
	public function getEntityWith()
	{
		return ['Award', 'User'];
	}

	public function canViewContent(Entity $entity, &$error = null)
	{
		/** @var \MemberAwards\Entity\UserAward $entity */
		return $entity->canView($error);
	}

	public function getOptOutActions()
	{
		return ['award'];
	}

	public function getOptOutDisplayOrder()
	{
		return 90000;
	}
}
