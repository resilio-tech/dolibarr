<?php
/* Copyright (C) 2026       Maximilien Valenzano    <slordef.vikamet@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 * or see https://www.gnu.org/
 */

/**
 *      \file       test/phpunit/DocGenericUserOdtTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/core/modules/user/doc/doc_generic_user_odt.modules.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class DocGenericUserOdtTest extends CommonClassTest
{
	/**
	 * Return an employee with HR data set in memory.
	 *
	 * @return User
	 */
	private function getEmployee(): User
	{
		global $db;

		$employee = new User($db);
		$employee->fetch(2);
		$employee->civility_code = 'MR';
		$employee->ref_employee = 'EMP-42';
		$employee->national_registration_number = '756.1234.5678.97';
		$employee->label_establishment = 'Geneva office';
		$employee->weeklyhours = 42.5;
		$employee->salary = 5000;
		$employee->salaryextra = 400;

		return $employee;
	}

	/**
	 * Return a non admin user with only the given rights.
	 *
	 * @param	array<string,array<string,array<string,int>|int>>	$rights		Rights to add, as module => permission => value
	 * @param	int													$id			Id of the user
	 * @return	User
	 */
	private function getGenerator(array $rights, int $id = 22): User
	{
		global $db;

		$generator = new User($db);
		$generator->fetch($id);
		$generator->admin = 0;
		$generator->rights = new stdClass();
		foreach ($rights as $module => $permissions) {
			$generator->rights->$module = json_decode((string) json_encode($permissions));
		}

		return $generator;
	}

	/**
	 * testEmployeeKeysForHrUser
	 *
	 * @return void
	 */
	public function testEmployeeKeysForHrUser(): void
	{
		global $conf, $user, $langs, $db;

		$langs = new Translate('', $conf);
		$langs->setDefaultLang('en_US');
		$outputlangs = new Translate('', $conf);
		$outputlangs->setDefaultLang('fr_FR');
		$user = $this->getGenerator(array('salaries' => array('readall' => 1), 'hrm' => array('read_personal_information' => array('read' => 1))));

		$generator = new doc_generic_user_odt($db);
		$keys = $generator->getSubstitutionarrayEmployee($this->getEmployee(), $outputlangs);

		$this->assertSame('Monsieur', $keys['myuser_civility']);
		$this->assertSame('EMP-42', $keys['myuser_ref_employee']);
		$this->assertSame('756.1234.5678.97', $keys['myuser_national_registration_number']);
		$this->assertSame('Geneva office', $keys['myuser_establishment']);
		$this->assertSame('42,5', $keys['myuser_weeklyhours']);
		$this->assertSame(price(5000, 0, $outputlangs, 1, -1, -1, $conf->currency), $keys['myuser_salary']);
		$this->assertSame(price(400, 0, $outputlangs, 1, -1, -1, $conf->currency), $keys['myuser_salaryextra']);
	}

	/**
	 * testEmployeeSalaryForManager
	 *
	 * @return void
	 */
	public function testEmployeeSalaryForManager(): void
	{
		global $conf, $user, $langs, $db;

		$user = $this->getGenerator(array('salaries' => array('read' => 1)), 11);
		$generator = new doc_generic_user_odt($db);

		$subordinate = $this->getEmployee();
		$keys = $generator->getSubstitutionarrayEmployee($subordinate, $langs);
		$this->assertSame(price(5000, 0, $langs, 1, -1, -1, $conf->currency), $keys['myuser_salary']);

		$other = $this->getEmployee();
		$other->fetch(18);
		$other->salary = 5000;
		$keys = $generator->getSubstitutionarrayEmployee($other, $langs);
		$this->assertSame('', $keys['myuser_salary']);
	}

	/**
	 * testEmployeeKeysHideSalaryAndPersonalInformationWithoutPermission
	 *
	 * @return void
	 */
	public function testEmployeeKeysHideSalaryAndPersonalInformationWithoutPermission(): void
	{
		global $user, $langs, $db;

		$user = $this->getGenerator(array());

		$generator = new doc_generic_user_odt($db);
		$keys = $generator->getSubstitutionarrayEmployee($this->getEmployee(), $langs);

		$this->assertSame('EMP-42', $keys['myuser_ref_employee']);
		$this->assertSame(price(42.5, 0, $langs, 1, 0), $keys['myuser_weeklyhours']);
		$this->assertSame('', $keys['myuser_national_registration_number']);
		$this->assertSame('', $keys['myuser_salary']);
		$this->assertSame('', $keys['myuser_salaryextra']);
	}

	/**
	 * testWriteFileSubstitutesEmployeeKeys
	 *
	 * @return void
	 */
	public function testWriteFileSubstitutesEmployeeKeys(): void
	{
		global $conf, $user, $langs, $db;

		$user = $this->getGenerator(array('salaries' => array('readall' => 1)));

		$template = $conf->user->dir_temp.'/template_contracttest.odt';
		dol_mkdir($conf->user->dir_temp);
		dol_copy(DOL_DOCUMENT_ROOT.'/install/doctemplates/users/template_user.odt', $template, '0', 1);
		$zip = new ZipArchive();
		$zip->open($template);
		$zip->addFromString('content.xml', str_replace('{myuser_fax}', '{myuser_salary} {myuser_ref_employee}', (string) $zip->getFromName('content.xml')));
		$zip->close();

		$generator = new doc_generic_user_odt($db);
		$result = $generator->write_file($this->getEmployee(), $langs, $template);

		$this->assertSame(1, $result, $generator->error);
		$zip->open($generator->result['fullpath']);
		$content = (string) $zip->getFromName('content.xml');
		$zip->close();
		dol_delete_file($generator->result['fullpath']);
		dol_delete_file($template);

		$this->assertStringContainsString(price(5000, 0, $langs, 1, -1, -1, $conf->currency).' EMP-42', $content);
	}
}
