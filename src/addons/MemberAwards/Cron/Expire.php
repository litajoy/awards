<?php

namespace MemberAwards\Cron;

class Expire
{
	public static function run()
	{
		/** @var \MemberAwards\Repository\Award $repo */
		$repo = \XF::repository('MemberAwards:Award');
		$repo->processExpiredAwards();
	}
}
