<?php

namespace MemberAwards;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;
use XF\Db\Schema\Alter;
use XF\Db\Schema\Create;

class Setup extends AbstractSetup
{
	use StepRunnerInstallTrait;
	use StepRunnerUpgradeTrait;
	use StepRunnerUninstallTrait;

	// ################################ INSTALL ################################

	public function installStep1()
	{
		$sm = $this->schemaManager();

		if (!$sm->tableExists('xf_ma_award'))
		{
		$sm->createTable('xf_ma_award', function (Create $table)
		{
			$table->addColumn('award_id', 'int')->autoIncrement();
			$table->addColumn('title', 'varchar', 100);
			$table->addColumn('description', 'text');
			$table->addColumn('icon_type', 'enum')->values(['fa', 'image'])->setDefault('fa');
			$table->addColumn('icon_value', 'varchar', 250)->setDefault('');
			$table->addColumn('points', 'int')->setDefault(0);
			$table->addColumn('award_type', 'enum')->values(['permanent', 'expiring'])->setDefault('permanent');
			$table->addColumn('default_duration_days', 'int')->unsigned()->setDefault(0);
			$table->addColumn('display_order', 'int')->unsigned()->setDefault(10);
			$table->addColumn('active', 'tinyint', 3)->unsigned()->setDefault(1);
			// Reserved for the future nominations feature so no schema change is needed to flag awards as nominatable.
			$table->addColumn('allow_nominations', 'tinyint', 3)->unsigned()->setDefault(0);
			$table->addKey('display_order');
		});
		}

		if (!$sm->tableExists('xf_ma_user_award'))
		{
		$sm->createTable('xf_ma_user_award', function (Create $table)
		{
			$table->addColumn('user_award_id', 'int')->autoIncrement();
			$table->addColumn('award_id', 'int')->unsigned();
			$table->addColumn('user_id', 'int')->unsigned();
			$table->addColumn('given_by_user_id', 'int')->unsigned()->setDefault(0);
			$table->addColumn('given_by_username', 'varchar', 50)->setDefault('');
			$table->addColumn('given_date', 'int')->unsigned()->setDefault(0);
			$table->addColumn('expiry_date', 'int')->unsigned()->setDefault(0);
			$table->addColumn('reason', 'text');
			// How the award was granted: 'manual' today, 'nomination' etc. later.
			$table->addColumn('source', 'varbinary', 25)->setDefault('manual');
			$table->addColumn('is_active', 'tinyint', 3)->unsigned()->setDefault(1);
			$table->addKey(['user_id', 'is_active']);
			$table->addKey(['award_id', 'given_date']);
			$table->addKey('given_date');
			$table->addKey(['is_active', 'expiry_date']);
		});
		}
	}

	public function installStep2()
	{
		if ($this->schemaManager()->columnExists('xf_user', 'ma_award_cache'))
		{
			return;
		}
		$this->schemaManager()->alterTable('xf_user', function (Alter $table)
		{
			$table->addColumn('ma_award_cache', 'mediumblob')->nullable();
		});
	}

	public function installStep3()
	{
		// Everyone who can view the forum can view awards.
		$this->applyGlobalPermission('memberAwards', 'view', 'general', 'view');

		// Administrators (group 3) and moderators (group 4) can grant/revoke on profiles.
		foreach ([3, 4] AS $userGroupId)
		{
			$this->db()->insert('xf_permission_entry', [
				'user_group_id' => $userGroupId,
				'user_id' => 0,
				'permission_group_id' => 'memberAwards',
				'permission_id' => 'grant',
				'permission_value' => 'allow',
				'permission_value_int' => 0,
			], false, 'permission_value = VALUES(permission_value)');
		}
	}

	public function postInstall(array &$stateChanges)
	{
		$this->app->jobManager()->enqueueUnique('permissionRebuild', 'XF:PermissionRebuild', [], false);
		\XF::repository('MemberAwards:Award')->rebuildAwardCache();
		$this->installTranslations();
	}

	protected function installTranslations()
	{
		try
		{
			\MemberAwards\Translations\Installer::install();
		}
		catch (\Exception $e)
		{
			\XF::logException($e, false, 'Member Awards translations: ');
		}
	}

	// ################################ UPGRADE ################################

	// Future upgrade steps go here as upgradeVERSIONIDStepN(), e.g. upgrade1010070Step1().

	public function postUpgrade($previousVersion, array &$stateChanges)
	{
		\XF::repository('MemberAwards:Award')->rebuildAwardCache();
		$this->installTranslations();
	}

	// ############################### UNINSTALL ###############################

	public function uninstallStep1()
	{
		$sm = $this->schemaManager();
		$sm->dropTable('xf_ma_award');
		$sm->dropTable('xf_ma_user_award');
	}

	public function uninstallStep2()
	{
		$this->schemaManager()->alterTable('xf_user', function (Alter $table)
		{
			$table->dropColumns(['ma_award_cache']);
		});
	}

	public function uninstallStep3()
	{
		$db = $this->db();
		$db->delete('xf_permission_entry', 'permission_group_id = ?', 'memberAwards');
		$db->delete('xf_permission_entry_content', 'permission_group_id = ?', 'memberAwards');
		$db->delete('xf_user_alert', 'content_type = ?', 'ma_user_award');
		$db->delete('xf_data_registry', 'data_key = ?', 'maAwards');
		$db->delete('xf_phrase', 'addon_id = ? AND language_id > 0', 'MemberAwards');

		\XF\Util\File::deleteAbstractedDirectory('data://ma_awards');
	}
}
