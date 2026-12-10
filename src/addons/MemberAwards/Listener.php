<?php

namespace MemberAwards;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Manager;
use XF\Mvc\Entity\Structure;

class Listener
{
	/**
	 * entity_structure, hint XF\Entity\User
	 */
	public static function userEntityStructure(Manager $em, Structure &$structure)
	{
		$structure->columns['ma_award_cache'] = [
			'type' => Entity::JSON_ARRAY,
			'nullable' => true,
			'default' => null,
			'changeLog' => false,
		];
		$structure->getters['ma_awards'] = ['getter' => 'getMaAwards', 'cache' => true];
		$structure->getters['ma_award_points'] = ['getter' => 'getMaAwardPoints', 'cache' => true];
	}
}
