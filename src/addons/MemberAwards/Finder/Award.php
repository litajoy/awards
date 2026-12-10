<?php

namespace MemberAwards\Finder;

use XF\Mvc\Entity\Finder;

class Award extends Finder
{
	public function activeOnly()
	{
		$this->where('active', 1);
		return $this;
	}

	public function inDisplayOrder()
	{
		$this->setDefaultOrder([['display_order', 'ASC'], ['title', 'ASC']]);
		return $this;
	}
}
