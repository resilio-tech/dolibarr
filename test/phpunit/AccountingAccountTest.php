<?php
/* Copyright (C) 2018 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 Alexandre Janniaux   <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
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
 *      \file       test/phpunit/AccountingAccountTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test
 *      \remarks    To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/accountancy/class/accountingaccount.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/accounting.lib.php';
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
class AccountingAccountTest extends CommonClassTest
{
	/**
	 * setUpBeforeClass
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		global $conf,$user,$langs,$db;
		$db->begin(); // This is to have all actions inside a transaction even if test launched without suite.

		if (!isModEnabled('accounting')) {
			print __METHOD__." module accounting must be enabled.\n";
			exit(1);
		}

		print __METHOD__."\n";
	}


	/**
	 * testAccountingAccountCreate
	 *
	 * @return  int		Id of created object
	 */
	public function testAccountingAccountCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new AccountingAccount($db);
		$localobject->fk_pcg_version = 'PCG99-ABREGE';
		$localobject->account_category = 0;
		$localobject->pcg_type = 'XXXXX';
		$localobject->pcg_subtype = 'XXXXX';
		$localobject->account_number = '411123456';
		$localobject->account_parent = 0;
		$localobject->label = 'Account specimen';
		$localobject->active = 0;
		$result = $localobject->create($user);

		print __METHOD__." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $result;
	}

	/**
	 * testAccountingAccountFetch
	 *
	 * @param   int $id     Id accounting account
	 * @return  AccountingAccount
	 *
	 * @depends	testAccountingAccountCreate
	 * The depends says test is run only if previous is ok
	 */
	public function testAccountingAccountFetch($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new AccountingAccount($db);
		$result = $localobject->fetch($id);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $localobject;
	}

	/**
	 * testAccountingAccountUpdate
	 *
	 * @param	AccountingAccount		$localobject	AccountingAccount
	 * @return	int							ID accounting account
	 *
	 * @depends	testAccountingAccountFetch
	 * The depends says test is run only if previous is ok
	 */
	public function testAccountingAccountUpdate($localobject)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject->label = 'New label';
		$result = $localobject->update($user);

		print __METHOD__." id=".$localobject->id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $localobject->id;
	}

	/**
	 * testAccountingAccountDelete
	 *
	 * @param   int $id         Id of accounting account
	 * @return  int				Result of delete
	 *
	 * @depends testAccountingAccountUpdate
	 * The depends says test is run only if previous is ok
	 */
	public function testAccountingAccountDelete($id)
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new AccountingAccount($db);
		$result = $localobject->fetch($id);
		$result = $localobject->delete($user);

		print __METHOD__." id=".$id." result=".$result."\n";
		$this->assertLessThan($result, 0);

		return $result;
	}

	/**
	 * testAccountingAccountCheckUsageExpenseReport
	 * An account bound to an expense report line must not be deleted.
	 *
	 * @return  void
	 */
	public function testAccountingAccountCheckUsageExpenseReport()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new AccountingAccount($db);
		$localobject->fk_pcg_version = 'PCG99-ABREGE';
		$localobject->pcg_type = 'XXXXX';
		$localobject->account_number = '625123456';
		$localobject->account_parent = 0;
		$localobject->label = 'Account bound to an expense report line';
		$id = $localobject->create($user);
		$this->assertGreaterThan(0, $id);

		$sql = "INSERT INTO ".$db->prefix()."expensereport_det (fk_expensereport, fk_c_type_fees, comments, qty, value_unit, date, fk_code_ventilation)";
		$sql .= " VALUES (0, 0, 'checkUsage test', 1, 10, '".$db->idate(dol_now())."', ".((int) $id).")";
		$resql = $db->query($sql);
		$this->assertNotFalse($resql, (string) $db->lasterror());

		$result = $localobject->checkUsage();
		print __METHOD__." id=".$id." checkUsage=".$result."\n";
		$this->assertEquals(0, $result);

		$result = $localobject->delete($user);
		$this->assertLessThanOrEqual(0, $result);
		$this->assertGreaterThan(0, (new AccountingAccount($db))->fetch($id));
	}

	/**
	 * testGetCurrentPeriodOfFiscalYear
	 *
	 * @return  int				Result of delete
	 *
	 * @depends testAccountingAccountDelete
	 * The depends says test is run only if previous is ok
	 */
	public function testGetCurrentPeriodOfFiscalYear()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;


		$result = getCurrentPeriodOfFiscalYear($db, $conf, null, 'tzserver');
		var_dump($result);

		print __METHOD__." date_start = ".dol_print_date($result['date_start'], 'dayhour', 'gmt')."\n";
		print __METHOD__." date_end   = ".dol_print_date($result['date_end'], 'dayhour', 'gmt')."\n";

		$this->assertArrayHasKey('date_start', $result);
		$this->assertArrayHasKey('date_end', $result);


		$result = getCurrentPeriodOfFiscalYear($db, $conf, null, 'gmt');
		var_dump($result);

		print __METHOD__." date_start = ".dol_print_date($result['date_start'], 'dayhour', 'gmt')."\n";
		print __METHOD__." date_end   = ".dol_print_date($result['date_end'], 'dayhour', 'gmt')."\n";

		$this->assertArrayHasKey('date_start', $result);
		$this->assertArrayHasKey('date_end', $result);

		return $result;
	}

	/**
	 * testAccountingSplitAmountPerYear
	 *
	 * @return	void
	 */
	public function testAccountingSplitAmountPerYear()
	{
		$this->assertSame(array(), accountingSplitAmountPerYear(1200, '2026-02-01', '2026-11-30 12:00:00', 2026));

		$result = accountingSplitAmountPerYear(1200, '2026-07-01', '2027-06-30', 2026);
		$this->assertSame(array(
			2026 => array('days' => 184.0, 'percent' => 50.41, 'amount' => 604.93),
			2027 => array('days' => 181.0, 'percent' => 49.59, 'amount' => 595.07),
		), $result);

		$result = accountingSplitAmountPerYear(1000, '2025-07-01', '2027-06-30', 2026);
		$this->assertSame(array(
			2025 => array('days' => 184.0, 'percent' => 25.21, 'amount' => 252.05),
			2026 => array('days' => 365.0, 'percent' => 50.0, 'amount' => 500.0),
			2027 => array('days' => 181.0, 'percent' => 24.79, 'amount' => 247.95),
		), $result);

		$result = accountingSplitAmountPerYear(100, '2026-12-31', '2028-01-01', 2026);
		$this->assertSame(array(2026, 2027, 2028), array_keys($result));
		$this->assertEqualsWithDelta(100, array_sum(array_column($result, 'amount')), 0.001);

		$this->assertSame(array(), accountingSplitAmountPerYear(1000, '2026-10-01', '2027-03-31', 2026, 0.5));

		$result = accountingSplitAmountPerYear(1000, '2026-10-01', '2027-03-31', 2027, 0.5, 0.5);
		$this->assertSame(array(
			2026 => array('days' => 1.0, 'percent' => 1.1, 'amount' => 10.99),
			2027 => array('days' => 90.0, 'percent' => 98.9, 'amount' => 989.01),
		), $result);
		$this->assertSame($result, accountingSplitAmountPerYear(1000, '2026-10-01', '2027-03-31', 2027, 0.5, 1));

		$result = accountingSplitAmountPerYear(1000, '2026-10-01', '2027-04-30', 2026, 0.5);
		$this->assertSame(array(
			2026 => array('days' => 92.0, 'percent' => 86.79, 'amount' => 867.92),
			2027 => array('days' => 14.0, 'percent' => 13.21, 'amount' => 132.08),
		), $result);
	}

	/**
	 * testAccountingSplitLinesPerYear
	 *
	 * @return	void
	 */
	public function testAccountingSplitLinesPerYear()
	{
		global $conf, $langs;
		$langs->load('accountancy');

		$this->assertSame(array(), accountingSplitLinesPerYear(1200, '2026-02-01', '2026-11-30', 2026, '706', '7718', '487', 'Subscription'));

		$this->assertSame(array(
			array('account' => '7718', 'subledger' => '706-2025', 'subledgeraccount' => '706', 'label' => 'Subscription July to June - 2025: 184 days (25.21 %)', 'amount' => 252.05),
			array('account' => '706', 'subledger' => '', 'subledgeraccount' => '', 'label' => 'Subscription July to June - 2026: 365 days (50 %)', 'amount' => 500.0),
			array('account' => '487', 'subledger' => '706-2027', 'subledgeraccount' => '706', 'label' => 'Subscription July to June - 2027: 181 days (24.79 %)', 'amount' => 247.95),
		), accountingSplitLinesPerYear(1000, '2025-07-01', '2027-06-30', 2026, '706', '7718', '487', "<b>Subscription</b>\nJuly to June"));

		$result = accountingSplitLinesPerYear(1200, '2027-01-01', '2027-12-31', 2026, '706', '7718', '487', '');
		$this->assertSame(array(array('account' => '487', 'subledger' => '706-2027', 'subledgeraccount' => '706', 'label' => '2027: 365 days (100 %)', 'amount' => 1200.0)), $result);

		$this->assertSame(array(
			array('account' => '7718', 'subledger' => '706-2026', 'subledgeraccount' => '706', 'label' => '2026: 1 days (1.1 %)', 'amount' => 10.99),
			array('account' => '706', 'subledger' => '', 'subledgeraccount' => '', 'label' => '2027: 90 days (98.9 %)', 'amount' => 989.01),
		), accountingSplitLinesPerYear(1000, '2026-10-01', '2027-03-31', 2027, '706', '7718', '487', '', 0.5, 0.5));

		$hosting = accountingSplitLinesPerYear(500, '2026-03-07', '2029-03-06', 2026, '6570', '6900', '1300', 'Hosting');
		$domain = accountingSplitLinesPerYear(100, '2026-03-30', '2029-03-29', 2026, '6570', '6900', '1300', 'Domain');
		$this->assertSame('Hosting - 2027: 365 days (33.3 %)', $hosting[1]['label']);
		$this->assertSame('Domain - 2027: 365 days (33.3 %)', $domain[1]['label']);

		$conf->global->MAIN_DISABLE_TRUNC = 1;
		$long = accountingSplitLinesPerYear(1200, '2027-01-01', '2027-12-31', 2026, '706', '7718', '487', str_repeat('a', 70));
		unset($conf->global->MAIN_DISABLE_TRUNC);
		$this->assertSame(str_repeat('a', 64).' - 2027: 365 days (100 %)', $long[0]['label']);
	}

	/**
	 * testAccountingAccountIsExcludedFromSplit
	 *
	 * @return	void
	 */
	public function testAccountingAccountIsExcludedFromSplit()
	{
		global $conf;
		$conf = $this->savconf;

		$conf->global->ACCOUNTING_SPLIT_AMOUNT_EXCLUDED_ACCOUNTS = '';
		$this->assertFalse(accountingAccountIsExcludedFromSplit('1500'));

		$conf->global->ACCOUNTING_SPLIT_AMOUNT_EXCLUDED_ACCOUNTS = '1,20';
		$this->assertTrue(accountingAccountIsExcludedFromSplit('1'));
		$this->assertTrue(accountingAccountIsExcludedFromSplit('1500'));
		$this->assertTrue(accountingAccountIsExcludedFromSplit('2010'));
		$this->assertFalse(accountingAccountIsExcludedFromSplit('2300'));
		$this->assertFalse(accountingAccountIsExcludedFromSplit('3400'));
	}

	/**
	 * testAccountingAmountDoneByEndOfYear
	 *
	 * @return	void
	 */
	public function testAccountingAmountDoneByEndOfYear()
	{
		$this->assertSame(1000.0, accountingAmountDoneByEndOfYear(1000, '2026-03-01', '2026-11-30', 2026));
		$this->assertSame(0.0, accountingAmountDoneByEndOfYear(1000, '2027-01-01', '2027-06-30', 2026));
		$this->assertSame(1000.0, accountingAmountDoneByEndOfYear(1000, '2026-12-01', '2026-01-01', 2026));
		$this->assertSame(505.49, accountingAmountDoneByEndOfYear(1000, '2026-10-01 00:00:00', '2027-03-31 00:00:00', 2026));
	}

	/**
	 * testAccountingOrderAmountsLeftToInvoice
	 *
	 * @return	void
	 */
	public function testAccountingOrderAmountsLeftToInvoice()
	{
		$this->assertSame(array('year' => 505.49, 'next' => 494.51), accountingOrderAmountsLeftToInvoice(1000, 505.49, 0));
		$this->assertSame(array('year' => 5.49, 'next' => 494.51), accountingOrderAmountsLeftToInvoice(1000, 505.49, 500));
		$this->assertSame(array('year' => 0.0, 'next' => 400.0), accountingOrderAmountsLeftToInvoice(1000, 505.49, 600));
		$this->assertSame(array('year' => 0.0, 'next' => 0.0), accountingOrderAmountsLeftToInvoice(1000, 1000, 1000));
		$this->assertSame(array('year' => 0.0, 'next' => 1000.0), accountingOrderAmountsLeftToInvoice(1000, 0, -200));
	}

	/**
	 * testAccountingOrdersLeftToInvoice
	 *
	 * @return	void
	 */
	public function testAccountingOrdersLeftToInvoice()
	{
		global $conf, $db, $mysoc;
		$conf = $this->savconf;
		$savedmodules = $conf->modules;
		$savedglobal = clone $conf->global;
		$conf->modules['multicurrency'] = 'multicurrency';
		$conf->global->ACCOUNTING_SERVICE_SOLD_ACCOUNT = '3400';
		$conf->global->ACCOUNTING_SERVICE_SOLD_EXPORT_ACCOUNT = '3410';
		$conf->global->ACCOUNTING_PRODUCT_SOLD_ACCOUNT = '3200';
		$conf->global->ACCOUNTING_ACCOUNT_CUSTOMER_DEPOSIT = '1';
		$conf->global->ACCOUNTANCY_USE_PRODUCT_ACCOUNT_ON_THIRDPARTY = '';
		$currency = $conf->currency;

		$insert = function (string $table, array $values) use ($db): int {
			$sql = "INSERT INTO ".$db->prefix().$table." (".implode(', ', array_keys($values)).") VALUES ('".implode("', '", array_map(array($db, 'escape'), array_map('strval', $values)))."')";
			$this->assertNotFalse($db->query($sql), (string) $db->lasterror());
			return $db->last_insert_id($db->prefix().$table);
		};
		$customer = function (string $countrycode) use ($insert, $db): int {
			$resql = $db->query("SELECT rowid FROM ".$db->prefix()."c_country WHERE code = '".$db->escape($countrycode)."'");
			return $insert('societe', array('nom' => 'Invoices to issue '.$countrycode, 'entity' => 1, 'fk_pays' => (int) $db->fetch_object($resql)->rowid));
		};
		$order = function (int $socid, string $ref, float $total, string $currency, float $rate, string $date, int $billed = 0) use ($insert): int {
			return $insert('commande', array('ref' => $ref, 'fk_soc' => $socid, 'entity' => 1, 'fk_statut' => 1, 'date_commande' => $date, 'facture' => $billed, 'total_ht' => $total / $rate, 'multicurrency_code' => $currency, 'multicurrency_tx' => $rate, 'multicurrency_total_ht' => $total));
		};
		$line = function (int $orderid, int $type, float $total, array $more = array()) use ($insert): void {
			$insert('commandedet', array('fk_commande' => $orderid, 'product_type' => $type, 'tva_tx' => 0, 'total_ht' => $total, 'multicurrency_total_ht' => $total) + $more);
		};
		$invoice = function (int $socid, int $orderid, string $ref, int $type, float $total, string $date, array $more = array(), ?float $linetotal = null) use ($insert): int {
			$id = $insert('facture', $more + array('ref' => $ref, 'fk_soc' => $socid, 'entity' => 1, 'type' => $type, 'fk_statut' => 1, 'datef' => $date, 'total_ht' => $total, 'multicurrency_total_ht' => $total));
			$insert('facturedet', array('fk_facture' => $id, 'total_ht' => $linetotal ?? $total, 'multicurrency_total_ht' => $linetotal ?? $total));
			if ($orderid) {
				$insert('element_element', array('fk_source' => $orderid, 'sourcetype' => 'commande', 'fk_target' => $id, 'targettype' => 'facture'));
			}
			return $id;
		};

		$socid = $customer($mysoc->country_code);
		$foreignsocid = $customer('US');

		// Order A is prorated on its line period, shares invoice F1 with order B and is billed after the year end
		$ordera = $order($socid, 'ITI-A', 1000, $currency, 1, '2090-09-01', 1);
		$line($ordera, 1, 1000, array('date_start' => '2090-10-01', 'date_end' => '2091-03-31'));
		$orderb = $order($socid, 'ITI-B', 2000, $currency, 1, '2090-06-01');
		$line($orderb, 0, 2000);
		$line($orderb, 9, 0, array('special_code' => 104777));
		$shared = $invoice($socid, $ordera, 'ITI-F1', 0, 900, '2090-11-30');
		$insert('element_element', array('fk_source' => $shared, 'sourcetype' => 'facture', 'fk_target' => $orderb, 'targettype' => 'commande'));
		$invoice($socid, 0, 'ITI-F2', 2, -300, '2090-12-15', array('fk_facture_source' => $shared));
		$invoice($socid, $ordera, 'ITI-F3', 0, 500, '2091-01-05');

		// Order C is in a currency with rates, with a deposit and a deposit line
		$orderc = $order($socid, 'ITI-C', 700, 'XTS', 4, '2090-05-01');
		$line($orderc, 1, 1000);
		$line($orderc, 1, -300, array('description' => '(DEPOSIT)'));
		$invoice($socid, $orderc, 'ITI-F4', 3, 300, '2090-06-01');
		$multicurrency = $insert('multicurrency', array('code' => 'XTS', 'name' => 'Test', 'entity' => 1, 'date_create' => '2090-01-01'));
		foreach (array('2090-01-01 10:00:00' => 8, '2090-12-31 10:00:00' => 2, '2091-01-01 10:00:00' => 5) as $date => $rate) {
			$insert('multicurrency_rate', array('fk_multicurrency' => $multicurrency, 'rate' => $rate, 'date_sync' => $date, 'entity' => 1));
		}

		// Order D is an export with a situation invoice whose lines carry the cumulated amount
		$orderd = $order($foreignsocid, 'ITI-D', 400, $currency, 1, '2090-03-01');
		$line($orderd, 1, 400);
		$invoice($foreignsocid, $orderd, 'ITI-F5', 0, 100, '2090-04-01', array('situation_cycle_ref' => 1, 'situation_counter' => 2), 250);

		// Order E is in a currency without rate, with a replaced invoice whose replacement has a credit note, and an invoice abandoned for a bad customer
		$ordere = $order($socid, 'ITI-E', 1000, 'XAU', 4, '2090-02-01');
		$line($ordere, 1, 1000);
		$replaced = $invoice($socid, $ordere, 'ITI-F6', 0, 400, '2090-02-10', array('fk_statut' => 3, 'close_code' => 'replaced', 'date_closing' => '2090-02-11 10:00:00'));
		$replacement = $invoice($socid, 0, 'ITI-F7', 1, 300, '2090-02-11', array('fk_facture_source' => $replaced));
		$invoice($socid, 0, 'ITI-F8', 2, -100, '2090-02-12', array('fk_facture_source' => $replacement));
		$invoice($socid, $ordere, 'ITI-F9', 0, 100, '2090-02-12', array('fk_statut' => 3, 'close_code' => 'badcustomer'));

		// Orders G and H share an invoice, G having a deposit line
		$orderg = $order($socid, 'ITI-G', 700, $currency, 1, '2090-07-01');
		$line($orderg, 1, 1000);
		$line($orderg, 1, -300, array('description' => '(DEPOSIT)'));
		$orderh = $order($socid, 'ITI-H', 1000, $currency, 1, '2090-07-01');
		$line($orderh, 1, 1000);
		$sharedg = $invoice($socid, $orderg, 'ITI-F10', 0, 2000, '2090-08-01');
		$insert('element_element', array('fk_source' => $orderh, 'sourcetype' => 'commande', 'fk_target' => $sharedg, 'targettype' => 'facture'));

		// Order I is invoiced by an invoice abandoned after the year end, order J by one abandoned within the year
		$orderi = $order($socid, 'ITI-I', 500, $currency, 1, '2090-07-01');
		$line($orderi, 1, 500);
		$invoice($socid, $orderi, 'ITI-F11', 0, 500, '2090-08-01', array('fk_statut' => 3, 'close_code' => 'abandon', 'date_closing' => '2091-01-10 10:00:00'));
		$orderj = $order($socid, 'ITI-J', 500, $currency, 1, '2090-07-01');
		$line($orderj, 1, 500);
		$invoice($socid, $orderj, 'ITI-F12', 0, 500, '2090-08-01', array('fk_statut' => 3, 'close_code' => 'abandon', 'date_closing' => '2090-12-10 10:00:00'));

		$rows = accountingOrdersLeftToInvoice($db, 2090);
		$this->assertIsArray($rows);
		$rows = array_column($rows, null, 'id');
		$amounts = function (int $id) use (&$rows): array {
			return array($rows[$id]['total'], $rows[$id]['invoiced'], $rows[$id]['year'], $rows[$id]['next'], $rows[$id]['credits']);
		};

		$this->assertSame(array(1000.0, 200.0, 305.49, 494.51, array(3400 => 305.49)), $amounts($ordera));
		$this->assertSame(array(2000.0, 400.0, 1600.0, 0.0, array(3200 => 1600.0)), $amounts($orderb));
		$this->assertSame(array(500.0, 0.0, 500.0, 0.0, array(3400 => 500.0)), $amounts($orderc));
		$this->assertSame(array(400.0, 100.0, 300.0, 0.0, array(3410 => 300.0)), $amounts($orderd));
		$this->assertSame(array(250.0, 75.0, 175.0, 0.0, array(3400 => 175.0)), $amounts($ordere));
		$this->assertSame(array(), array_intersect(array($orderg, $orderh, $orderi), array_keys($rows)));
		$this->assertSame(array(500.0, 0.0, 500.0, 0.0, array(3400 => 500.0)), $amounts($orderj));

		$conf->global->ACCOUNTING_ACCOUNT_CUSTOMER_DEPOSIT = '';
		$rows = array_column(accountingOrdersLeftToInvoice($db, 2090), null, 'id');
		$this->assertSame(array(350.0, 150.0, 200.0, 0.0, array(3400 => 200.0)), $amounts($orderc));

		$conf->modules = $savedmodules;
		$conf->global = $savedglobal;
	}

	/**
	 * testAccountingProrateAmountOnAccounts
	 *
	 * @return	void
	 */
	public function testAccountingProrateAmountOnAccounts()
	{
		$this->assertSame(array('3200' => 100.0), accountingProrateAmountOnAccounts(100, array('3200' => 505.49)));
		$this->assertSame(array('3200' => 33.33, '3400' => 66.67), accountingProrateAmountOnAccounts(100, array('3200' => 100, '3400' => 200)));
		$this->assertSame(array('3200' => 33.33, '3400' => 33.33, '3600' => 33.34), accountingProrateAmountOnAccounts(100, array('3200' => 1, '3400' => 1, '3600' => 1)));
	}

	/**
	 * testAccountingVatReverseChargeIsBooked
	 *
	 * @return	void
	 */
	public function testAccountingVatReverseChargeIsBooked()
	{
		global $conf, $mysoc;

		$savcountrycode = $mysoc->country_code;

		$mysoc->country_code = 'FR';
		$this->assertTrue(accountingVatReverseChargeIsBooked(1));
		$this->assertFalse(accountingVatReverseChargeIsBooked(0));

		$mysoc->country_code = 'CH';
		$this->assertFalse(accountingVatReverseChargeIsBooked(1));
		$conf->global->ACCOUNTING_FORCE_ENABLE_VAT_REVERSE_CHARGE = 1;
		$this->assertTrue(accountingVatReverseChargeIsBooked(1));
		$this->assertFalse(accountingVatReverseChargeIsBooked(0));

		unset($conf->global->ACCOUNTING_FORCE_ENABLE_VAT_REVERSE_CHARGE);
		$mysoc->country_code = $savcountrycode;
	}

	/**
	 * testAccountingReverseChargeVat
	 *
	 * @return	void
	 */
	public function testAccountingReverseChargeVat()
	{
		$this->assertSame(array('rate' => '5.5', 'code' => ''), accountingReverseChargeVat('5.5', null));
		$this->assertSame(array('rate' => '0', 'code' => ''), accountingReverseChargeVat('0', ''));
		$this->assertSame(array('rate' => '20', 'code' => ''), accountingReverseChargeVat(null, null));
	}
}
