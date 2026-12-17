<?php
/* Copyright (C) 2025       Thomas Negre            <tnegre@open-dsi.fr>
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
 *      \file       test/phpunit/BonVirementTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db;
require_once dirname(__FILE__).'/../../htdocs/master.inc.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/admin.lib.php';
require_once dirname(__FILE__).'/../../htdocs/compta/prelevement/class/bonprelevement.class.php';
require_once dirname(__FILE__).'/../../htdocs/fourn/class/fournisseur.facture.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/companybankaccount.class.php';
require_once dirname(__FILE__).'/../../htdocs/compta/bank/class/account.class.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/expensereport/class/expensereport.class.php';
require_once dirname(__FILE__).'/../../htdocs/user/class/userbankaccount.class.php';
require_once dirname(__FILE__).'/../../htdocs/salaries/class/salary.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

$langs->load("main");


/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class BonVirementTest extends CommonClassTest
{
	// ---------------------------------------------------------------------------
	// Test IBANs valid (mod97 check compliant).
	// Distinct from BonPrelevementTest IBANs to avoid collisions when both
	// suites run against the same database instance.
	// ---------------------------------------------------------------------------
	const IBAN_A_DEFAULT  = 'FR7630001007941234567890670'; // default bank account of COMPANY_A
	const IBAN_A_SPECIFIC = 'FR7630001007941234567890767'; // specific bank account of COMPANY_A
	const IBAN_B_DEFAULT  = 'FR7630001007941234567890864'; // default bank account of COMPANY_B
	const IBAN_B_SPECIFIC = 'FR7630001007941234567890961'; // specific bank account of COMPANY_B
	const BIC             = 'BNPAFRPPXXX';
	const XSD_PAIN_001    = __DIR__.'/../assets/xsd/pain.001.001.03.xsd';
	const XSD_PAIN_001_V9 = __DIR__.'/../assets/xsd/pain.001.001.09.xsd';
	const XSD_PAIN_001_V9_CH = __DIR__.'/../assets/xsd/pain.001.001.09.ch.03.xsd';
	const IBAN_CH         = 'CH9300762011623852957';
	const IBAN_DE         = 'DE89370400440532013000';
	const IBAN_POSTFINANCE = 'CH0309000000250090342';
	const QRIBAN_CH       = 'CH4431999123000889012';
	const QRREFERENCE     = '210000000003139471430009017';
	const BIC_CH          = 'UBSWCHZH80A';
	const IBAN_EMPLOYEE   = 'FR7630001007941234567891155';
	const IBAN_EMPLOYEE_2 = 'FR7630001007941234567891252';
	const IBAN_EMPLOYEE_3 = 'FR7630001007941234567891349';

	// ---------------------------------------------------------------------------
	// Shared fixtures created once in setUpBeforeClass(),
	// inside the parent transaction (rolled back by tearDownAfterClass()).
	// ---------------------------------------------------------------------------
	/** @var int Row ID of COMPANY_A */
	protected static $socidA = 0;
	/** @var int Row ID of COMPANY_B */
	protected static $socidB = 0;
	/** @var int Row ID of the default bank account of COMPANY_A */
	protected static $ribADefaultId = 0;
	/** @var int Row ID of the specific bank account of COMPANY_A */
	protected static $ribASpecificId = 0;
	/** @var int Row ID of the default bank account of COMPANY_B */
	protected static $ribBDefaultId = 0;
	/** @var int Row ID of the specific bank account of COMPANY_B */
	protected static $ribBSpecificId = 0;
	/** @var int Row ID of the issuer bank account (llx_bank_account) */
	protected static $fkBankAccount = 0;
	/** @var array<string,?string> Constants changed by setCompanyAddressForVersion9(), with the value to restore */
	private $savedConstants = array();

	/**
	 * setUpBeforeClass
	 *
	 * Creates shared fixtures for all tests in this class:
	 *   - COMPANY_A and COMPANY_B (French supplier third parties)
	 *   - Two bank accounts per company (one default, one specific)
	 *   - One issuer bank account used for BonPrelevement generation
	 *
	 * Everything is created inside the parent transaction;
	 * the final rollback in tearDownAfterClass() removes all this data.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		global $db, $user;
		parent::setUpBeforeClass(); // Opens the parent transaction ($db->begin())

		// Enable required modules if not already active
		if (!isModEnabled('paymentbybanktransfer')) {
			activateModule('modPaymentByBankTransfer', 1, 1);
		}
		if (!isModEnabled('fournisseur')) {
			activateModule('modFournisseur', 1, 1);
		}

		// ------------------------------------------------------------------
		// COMPANY_A: French supplier third party
		// ------------------------------------------------------------------
		$socA = new Societe($db);
		$socA->name = 'BonVirementTest CompanyA';
		$socA->fournisseur = 1;
		$socA->country_id = 1; // France (rowid=1 in c_country)
		$socA->code_fournisseur = -1; // -1 = auto-generate supplier code
		self::$socidA = (int) $socA->create($user);

		// RIB_A_DEFAULT: first bank account for COMPANY_A, will be the default (default_rib=1)
		$ribADef = new CompanyBankAccount($db);
		$ribADef->socid = self::$socidA;
		$ribADef->type = 'ban';
		$ribADef->iban = self::IBAN_A_DEFAULT;
		$ribADef->bic = self::BIC;
		$ribADef->default_rib = 1;
		self::$ribADefaultId = (int) $ribADef->create($user);
		$ribADef->update($user);

		// RIB_A_SPECIFIC: second bank account for COMPANY_A, non-default
		$ribASpec = new CompanyBankAccount($db);
		$ribASpec->socid = self::$socidA;
		$ribASpec->type = 'ban';
		$ribASpec->iban = self::IBAN_A_SPECIFIC;
		$ribASpec->bic = self::BIC;
		$ribASpec->default_rib = 0;
		self::$ribASpecificId = (int) $ribASpec->create($user);
		$ribASpec->update($user);

		// ------------------------------------------------------------------
		// COMPANY_B: same structure, distinct IBANs
		// ------------------------------------------------------------------
		$socB = new Societe($db);
		$socB->name = 'BonVirementTest CompanyB';
		$socB->fournisseur = 1;
		$socB->country_id = 1;
		$socB->code_fournisseur = -1;
		self::$socidB = (int) $socB->create($user);

		$ribBDef = new CompanyBankAccount($db);
		$ribBDef->socid = self::$socidB;
		$ribBDef->type = 'ban';
		$ribBDef->iban = self::IBAN_B_DEFAULT;
		$ribBDef->bic = self::BIC;
		$ribBDef->default_rib = 1;
		self::$ribBDefaultId = (int) $ribBDef->create($user);
		$ribBDef->update($user);

		$ribBSpec = new CompanyBankAccount($db);
		$ribBSpec->socid = self::$socidB;
		$ribBSpec->type = 'ban';
		$ribBSpec->iban = self::IBAN_B_SPECIFIC;
		$ribBSpec->bic = self::BIC;
		$ribBSpec->default_rib = 0;
		self::$ribBSpecificId = (int) $ribBSpec->create($user);
		$ribBSpec->update($user);

		// ------------------------------------------------------------------
		// Issuer bank account (llx_bank_account) passed as fk_bank_account
		// ------------------------------------------------------------------
		$account = new Account($db);
		$account->ref = 'BONVIR-TEST';
		$account->label = 'BonVirementTest Issuer';
		$account->country_id = 1; // France
		$account->date_solde = dol_now();
		$account->iban = 'FR7630001007941234567891058'; // valid IBAN, not used in assertions
		$account->bic = self::BIC;
		$account->ics = 'FR77ZZZ123456789'; // SEPA identifier (also used for bank-transfer)
		$account->ics_transfer = 'FR77ZZZ123456789'; // used when SEPA_USE_IDS is enabled
		$account->owner_name = 'TestCorp';
		$account->currency_code = 'EUR';
		self::$fkBankAccount = (int) $account->create($user);
	}

	/**
	 * Init phpunit tests
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();

		// This const is tested in prelevement_check_config(), it SHOULD be set.
		$this->savconf->global->PAYMENTBYBANKTRANSFER_ID_BANKACCOUNT = self::$fkBankAccount;
	}

	/**
	 * End phpunit tests
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		foreach ($this->savedConstants as $name => $value) {
			if ($value === null) {
				unset($conf->global->$name);
			} else {
				$conf->global->$name = $value;
			}
		}
		$this->savedConstants = array();

		parent::tearDown();
	}

	/**
	 * testBonVirementCreate
	 *
	 * Non-regression test: verifies that create() in simulation mode
	 * with no pending payment requests returns 0 (no requests processed, no error).
	 *
	 * @return	int
	 */
	public function testBonVirementCreate()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$localobject = new BonPrelevement($db);
		$result = $localobject->Create(0, 0, 'simu');

		print __METHOD__." result=".$result."\n";
		$this->assertEquals($result, 0);

		return $result;
	}

	/**
	 * testTwoSuppliersSpecificRib
	 *
	 * Verifies that when two different suppliers each have one invoice with a
	 * specific bank account forced in the bank transfer request, the generated
	 * SEPA file contains the forced IBAN for each transaction (not the
	 * supplier's default bank account.)
	 *
	 * Scenario:
	 *   INV_A (100) -> request with RIB_A_SPECIFIC -> expects IBAN_A_SPECIFIC
	 *   INV_B (300) -> request with RIB_B_SPECIFIC -> expects IBAN_B_SPECIFIC
	 *
	 * @return void
	 */
	public function testTwoSuppliersSpecificRib()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->assertGreaterThan(0, self::$socidA, 'setUpBeforeClass() did not create fixtures (socidA)');
		$this->assertGreaterThan(0, self::$fkBankAccount, 'setUpBeforeClass() did not create issuer account');

		// Create one invoice for COMPANY_A (100) and one for COMPANY_B (300)
		$facA = $this->createValidatedSupplierInvoice(self::$socidA, 100.0);
		$facB = $this->createValidatedSupplierInvoice(self::$socidB, 300.0);

		// Link each invoice to its specific bank account (not the default)
		$demAId = $this->createPaymentRequest($facA, 100.0, self::$ribASpecificId);
		$demBId = $this->createPaymentRequest($facB, 300.0, self::$ribBSpecificId);

		// Generate the bank transfer order with both requests
		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer',
							   array($demAId, $demBId), self::$fkBankAccount);
		$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error);

		// Parse the SEPA file and extract IBAN -> amount pairs
		$ibanAmounts = $this->parseSepaIbanAmounts($bon->filename);

		// Invoice A must use COMPANY_A's specific IBAN
		$this->assertEquals(100.0, $ibanAmounts[self::IBAN_A_SPECIFIC],
			'COMPANY_A invoice must use IBAN_A_SPECIFIC (forced bank account)');
		// Invoice B must use COMPANY_B's specific IBAN
		$this->assertEquals(300.0, $ibanAmounts[self::IBAN_B_SPECIFIC],
			'COMPANY_B invoice must use IBAN_B_SPECIFIC (forced bank account)');
		// Total must be 100 + 300
		$this->assertEquals(400.0, $bon->total,
			'Order total must equal the sum of both invoices');

		$this->assertSepaXmlValid($bon->filename);
	}

	/**
	 * testTwoSuppliersDefaultRib
	 *
	 * Verifies that when two different suppliers each have one invoice with no
	 * forced bank account in the bank transfer request (fk_societe_rib IS NULL),
	 * the generated SEPA file contains each supplier's default IBAN (default_rib=1).
	 *
	 * Scenario:
	 *   INV_A (100) -> request with no forced RIB -> expects IBAN_A_DEFAULT
	 *   INV_B (300) -> request with no forced RIB -> expects IBAN_B_DEFAULT
	 *
	 * @return void
	 */
	public function testTwoSuppliersDefaultRib()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->assertGreaterThan(0, self::$socidA, 'setUpBeforeClass() did not create fixtures (socidA)');
		$this->assertGreaterThan(0, self::$fkBankAccount, 'setUpBeforeClass() did not create issuer account');

		// Create one invoice for COMPANY_A (100) and one for COMPANY_B (300)
		$facA = $this->createValidatedSupplierInvoice(self::$socidA, 100.0);
		$facB = $this->createValidatedSupplierInvoice(self::$socidB, 300.0);

		// No forced bank account: fk_societe_rib will be NULL -> default RIB used
		$demAId = $this->createPaymentRequest($facA, 100.0);
		$demBId = $this->createPaymentRequest($facB, 300.0);

		// Generate the bank transfer order with both requests
		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer',
							   array($demAId, $demBId), self::$fkBankAccount);
		$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error);

		// Parse the SEPA file and extract IBAN -> amount pairs
		$ibanAmounts = $this->parseSepaIbanAmounts($bon->filename);

		// Invoice A must use COMPANY_A's default IBAN
		$this->assertEquals(100.0, $ibanAmounts[self::IBAN_A_DEFAULT],
			'COMPANY_A invoice must use IBAN_A_DEFAULT (default_rib=1, no forced account)');
		// Invoice B must use COMPANY_B's default IBAN
		$this->assertEquals(300.0, $ibanAmounts[self::IBAN_B_DEFAULT],
			'COMPANY_B invoice must use IBAN_B_DEFAULT (default_rib=1, no forced account)');
		// No specific IBAN must appear in this order
		$this->assertArrayNotHasKey(self::IBAN_A_SPECIFIC, $ibanAmounts,
			'IBAN_A_SPECIFIC must not appear when no RIB is forced for COMPANY_A');
		$this->assertArrayNotHasKey(self::IBAN_B_SPECIFIC, $ibanAmounts,
			'IBAN_B_SPECIFIC must not appear when no RIB is forced for COMPANY_B');
		// Total must be 100 + 300
		$this->assertEquals(400.0, $bon->total,
			'Order total must equal the sum of both invoices');

		$this->assertSepaXmlValid($bon->filename);
	}

	/**
	 * testTwoSuppliersDefaultRibFilteredToFirst
	 *
	 * Verifies that when $dids is limited to only the first payment request,
	 * only COMPANY_A's invoice appears in the SEPA file (even though a second
	 * request exists in the database for COMPANY_B.)
	 *
	 * Scenario:
	 *   INV_A (100) -> request with no forced RIB -> expects IBAN_A_DEFAULT  (in $dids)
	 *   INV_B (300) -> request with no forced RIB -> must NOT appear in file  (not in $dids)
	 *
	 * @return void
	 */
	public function testTwoSuppliersDefaultRibFilteredToFirst()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->assertGreaterThan(0, self::$socidA, 'setUpBeforeClass() did not create fixtures (socidA)');
		$this->assertGreaterThan(0, self::$fkBankAccount, 'setUpBeforeClass() did not create issuer account');

		// Create one invoice for each supplier
		$facA = $this->createValidatedSupplierInvoice(self::$socidA, 100.0);
		$facB = $this->createValidatedSupplierInvoice(self::$socidB, 300.0);

		// Create both payment requests (no forced bank account for either)
		$demAId = $this->createPaymentRequest($facA, 100.0);
		$demBId = $this->createPaymentRequest($facB, 300.0); // exists in DB but excluded from $dids

		// Generate the order with ONLY the first request ($demAId)
		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer',
							   array($demAId), self::$fkBankAccount);
		$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error);

		$ibanAmounts = $this->parseSepaIbanAmounts($bon->filename);

		// COMPANY_A must appear with its default IBAN
		$this->assertEquals(100.0, $ibanAmounts[self::IBAN_A_DEFAULT],
			'COMPANY_A invoice must use IBAN_A_DEFAULT when no RIB is forced');
		// COMPANY_B must NOT appear since its request was not in $dids
		$this->assertArrayNotHasKey(self::IBAN_B_DEFAULT, $ibanAmounts,
			'COMPANY_B must not appear: its request was excluded from $dids');
		// Total must be 100 only
		$this->assertEquals(100.0, $bon->total,
			'Order total must equal only the included request');

		$this->assertSepaXmlValid($bon->filename);
	}

	/**
	 * testOneSupplierTwoRibs
	 *
	 * Verifies that for the same supplier with two invoices, the bank account
	 * selection is correct based on whether a specific account is forced:
	 *   - A request with a forced bank account uses that specific IBAN.
	 *   - A request without a forced account (ribId=0) falls back to the
	 *     supplier's default bank account (default_rib=1).
	 * No IBAN from COMPANY_B should appear in the file.
	 *
	 * Scenario:
	 *   INV_A1 (100) -> request with RIB_A_SPECIFIC -> expects IBAN_A_SPECIFIC
	 *   INV_A2 (200) -> request without forced RIB  -> expects IBAN_A_DEFAULT
	 *
	 * @return void
	 */
	public function testOneSupplierTwoRibs()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->assertGreaterThan(0, self::$socidA, 'setUpBeforeClass() did not create fixtures (socidA)');
		$this->assertGreaterThan(0, self::$fkBankAccount, 'setUpBeforeClass() did not create issuer account');

		// Two invoices for COMPANY_A with different amounts
		$facA1 = $this->createValidatedSupplierInvoice(self::$socidA, 100.0);
		$facA2 = $this->createValidatedSupplierInvoice(self::$socidA, 200.0);

		// First request: specific bank account forced (not the default)
		$demA1Id = $this->createPaymentRequest($facA1, 100.0, self::$ribASpecificId);
		// Second request: no forced bank account (ribId=0 -> default will be used)
		$demA2Id = $this->createPaymentRequest($facA2, 200.0);

		// Generate the order with both COMPANY_A requests only
		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer',
							   array($demA1Id, $demA2Id), self::$fkBankAccount);
		$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error);

		$ibanAmounts = $this->parseSepaIbanAmounts($bon->filename);

		// INV_A1: forced bank account -> must use IBAN_A_SPECIFIC
		$this->assertEquals(100.0, $ibanAmounts[self::IBAN_A_SPECIFIC],
			'INV_A1 with forced bank account must use IBAN_A_SPECIFIC');
		// INV_A2: no forced account -> must fall back to default IBAN_A_DEFAULT
		$this->assertEquals(200.0, $ibanAmounts[self::IBAN_A_DEFAULT],
			'INV_A2 without forced account must use IBAN_A_DEFAULT (default_rib=1)');
		// No IBAN from COMPANY_B must appear in this order
		$this->assertArrayNotHasKey(self::IBAN_B_DEFAULT, $ibanAmounts,
			'COMPANY_B bank account must not appear in a COMPANY_A-only order');
		$this->assertEquals(300.0, $bon->total);

		$this->assertSepaXmlValid($bon->filename);
	}

	/**
	 * testOneSupplierTwoRibsSpecificOnly
	 *
	 * Verifies that when $dids contains only the request with the specific bank
	 * account, only that invoice appears in the SEPA file (even though a second
	 * request using the default RIB exists in the database.)
	 *
	 * Scenario:
	 *   INV_A1 (100) -> request with RIB_A_SPECIFIC -> expects IBAN_A_SPECIFIC  (in $dids)
	 *   INV_A2 (200) -> request without forced RIB   -> must NOT appear in file   (not in $dids)
	 *
	 * @return void
	 */
	public function testOneSupplierTwoRibsSpecificOnly()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->assertGreaterThan(0, self::$socidA, 'setUpBeforeClass() did not create fixtures (socidA)');
		$this->assertGreaterThan(0, self::$fkBankAccount, 'setUpBeforeClass() did not create issuer account');

		// Two invoices for COMPANY_A with different amounts
		$facA1 = $this->createValidatedSupplierInvoice(self::$socidA, 100.0);
		$facA2 = $this->createValidatedSupplierInvoice(self::$socidA, 200.0);

		// First request: specific bank account forced
		$demA1Id = $this->createPaymentRequest($facA1, 100.0, self::$ribASpecificId);
		// Second request: no forced bank account (exists in DB but excluded from $dids)
		$demA2Id = $this->createPaymentRequest($facA2, 200.0);

		// Generate the order with ONLY the specific-RIB request ($demA1Id)
		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer',
							   array($demA1Id), self::$fkBankAccount);
		$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error);

		$ibanAmounts = $this->parseSepaIbanAmounts($bon->filename);

		// INV_A1 must appear with the forced specific IBAN
		$this->assertEquals(100.0, $ibanAmounts[self::IBAN_A_SPECIFIC],
			'INV_A1 with forced bank account must use IBAN_A_SPECIFIC');
		// INV_A2 must NOT appear since its request was not in $dids
		$this->assertArrayNotHasKey(self::IBAN_A_DEFAULT, $ibanAmounts,
			'INV_A2 must not appear: its request was excluded from $dids');
		// Total must be 100 only
		$this->assertEquals(100.0, $bon->total,
			'Order total must equal only the included request');

		$this->assertSepaXmlValid($bon->filename);
	}

	/**
	 * testMixedOrderFourInvoices
	 *
	 * Verifies that bank account assignment remains correct when bank transfer
	 * requests from two suppliers are interleaved (A1, B1, A2, B2).
	 * The test guards against cross-contamination between suppliers or between
	 * consecutive requests.
	 *
	 * Scenario (requests created in interleaved order):
	 *   INV_A1 (100) -> forced: RIB_A_SPECIFIC -> expects IBAN_A_SPECIFIC
	 *   INV_B1 (300) -> no forced RIB -> default  -> expects IBAN_B_DEFAULT
	 *   INV_A2 (200) -> no forced RIB -> default  -> expects IBAN_A_DEFAULT
	 *   INV_B2 (400) -> forced: RIB_B_SPECIFIC -> expects IBAN_B_SPECIFIC
	 *
	 * @return void
	 */
	public function testMixedOrderFourInvoices()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->assertGreaterThan(0, self::$socidA, 'setUpBeforeClass() did not create fixtures (socidA)');
		$this->assertGreaterThan(0, self::$fkBankAccount, 'setUpBeforeClass() did not create issuer account');

		// Interleaved invoices: A1, B1, A2, B2
		$facA1 = $this->createValidatedSupplierInvoice(self::$socidA, 100.0);
		$facB1 = $this->createValidatedSupplierInvoice(self::$socidB, 300.0);
		$facA2 = $this->createValidatedSupplierInvoice(self::$socidA, 200.0);
		$facB2 = $this->createValidatedSupplierInvoice(self::$socidB, 400.0);

		// Interleaved requests: forced, no RIB, no RIB, forced
		$demA1Id = $this->createPaymentRequest($facA1, 100.0, self::$ribASpecificId); // forced
		$demB1Id = $this->createPaymentRequest($facB1, 300.0);                        // -> RIB_B_DEFAULT
		$demA2Id = $this->createPaymentRequest($facA2, 200.0);                        // -> RIB_A_DEFAULT
		$demB2Id = $this->createPaymentRequest($facB2, 400.0, self::$ribBSpecificId); // forced

		// Generate the order with all four requests in interleaved order
		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer',
							   array($demA1Id, $demB1Id, $demA2Id, $demB2Id), self::$fkBankAccount);
		$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error);

		$ibanAmounts = $this->parseSepaIbanAmounts($bon->filename);

		// Verify each invoice is matched to the correct IBAN with no cross-contamination
		$this->assertEquals(100.0, $ibanAmounts[self::IBAN_A_SPECIFIC],
			'INV_A1 with forced bank account must use IBAN_A_SPECIFIC');
		$this->assertEquals(300.0, $ibanAmounts[self::IBAN_B_DEFAULT],
			'INV_B1 without forced account must use IBAN_B_DEFAULT (default_rib=1 of COMPANY_B)');
		$this->assertEquals(200.0, $ibanAmounts[self::IBAN_A_DEFAULT],
			'INV_A2 without forced account must use IBAN_A_DEFAULT (default_rib=1 of COMPANY_A)');
		$this->assertEquals(400.0, $ibanAmounts[self::IBAN_B_SPECIFIC],
			'INV_B2 with forced bank account must use IBAN_B_SPECIFIC');
		$this->assertEquals(1000.0, $bon->total,
			'Order total must equal the sum of all four invoices');

		$this->assertSepaXmlValid($bon->filename);
	}

	/**
	 * testGenerateWithSepaSchemaVersion9
	 *
	 * With PAYMENTBYBANKTRANSFER_SEPA_SCHEMA_VERSION=9 the file is a pain.001.001.09 that passes the ISO and the
	 * Swiss SPS schemas, a long street continues on a second AdrLine and an invoice paid to a QR-IBAN carries its
	 * QR reference.
	 *
	 * @return void
	 */
	public function testGenerateWithSepaSchemaVersion9()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->setCompanyAddressForVersion9();

		$longstreet = 'Avenue de la Gare 12 Batiment B troisieme etage porte de gauche apres l ascenseur';
		$socidC = $this->createSwissSupplier('BonVirementTest CompanyC', $longstreet, self::IBAN_CH);
		$socidD = $this->createSwissSupplier('BonVirementTest CompanyD', 'Rue du Lac 1', self::QRIBAN_CH);

		$facC = $this->createValidatedSupplierInvoice($socidC, 150.0);
		$facD = $this->createValidatedSupplierInvoice($socidD, 250.0);
		$facD->payment_reference = self::QRREFERENCE;
		$this->assertGreaterThan(0, $facD->update($user), 'FactureFournisseur::update() failed: '.$facD->error);

		$demCId = $this->createPaymentRequest($facC, 150.0);
		$demDId = $this->createPaymentRequest($facD, 250.0);

		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demCId, $demDId), self::$fkBankAccount);
		$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));

		$this->assertXmlValidAgainst($bon->filename, self::XSD_PAIN_001_V9);
		$this->assertXmlValidAgainst($bon->filename, self::XSD_PAIN_001_V9_CH);

		$xml = simplexml_load_file($bon->filename);
		$xml->registerXPathNamespace('ns', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09');

		$this->assertCount(1, $xml->xpath('//ns:PmtInf/ns:ReqdExctnDt/ns:Dt'));
		$this->assertCount(1, $xml->xpath('//ns:DbtrAgt/ns:FinInstnId/ns:BICFI'));

		$adrlines = $xml->xpath('//ns:CdtTrfTxInf[ns:CdtrAcct/ns:Id/ns:IBAN="'.self::IBAN_CH.'"]/ns:Cdtr/ns:PstlAdr/ns:AdrLine');
		$this->assertCount(2, $adrlines, 'A street longer than 70 chars must continue on a second AdrLine');
		$this->assertSame('Avenue de la Gare 12 Batiment B troisieme etage porte de gauche apres', (string) $adrlines[0]);
		$this->assertSame('l ascenseur', (string) $adrlines[1]);
		$this->assertCount(0, $xml->xpath('//ns:StrtNm'));

		$qrr = $xml->xpath('//ns:CdtTrfTxInf[ns:CdtrAcct/ns:Id/ns:IBAN="'.self::QRIBAN_CH.'"]/ns:RmtInf/ns:Strd/ns:CdtrRefInf');
		$this->assertCount(1, $qrr, 'The invoice paid to a QR-IBAN must carry its QR reference');
		$this->assertSame('QRR', (string) $qrr[0]->Tp->CdOrPrtry->Prtry);
		$this->assertSame(self::QRREFERENCE, (string) $qrr[0]->Ref);
	}

	/**
	 * testFormatOfTheBankAccount
	 *
	 * The file uses the format of the bank account it is issued from, whatever the format of the setup.
	 *
	 * @return void
	 */
	public function testFormatOfTheBankAccount()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->setCompanyAddressForVersion9();

		$account = new Account($db);
		$account->ref = 'BONVIR-SEPA3';
		$account->label = 'BonVirementTest pain.001.001.03';
		$account->country_id = 1;
		$account->date_solde = dol_now();
		$account->iban = 'FR7630001007941234567891058';
		$account->bic = self::BIC;
		$account->owner_name = 'TestCorp';
		$account->currency_code = 'EUR';
		$account->sepa_transfer_schema_version = '3';
		$this->assertGreaterThan(0, $account->create($user), $account->errorsToString());

		$facA = $this->createValidatedSupplierInvoice(self::$socidA, 100.0);
		$demAId = $this->createPaymentRequest($facA, 100.0);

		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demAId), $account->id);
		$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));

		$this->assertStringContainsString('urn:iso:std:iso:20022:tech:xsd:pain.001.001.03', (string) file_get_contents($bon->filename));
		$this->assertSepaXmlValid($bon->filename);
	}

	/**
	 * testChargeBearerOfTheBankAccount
	 *
	 * The payments outside SEPA get the fee payer of the bank account the file is issued from, the SEPA ones stay SLEV.
	 *
	 * @return void
	 */
	public function testChargeBearerOfTheBankAccount()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$conf->modules['multicurrency'] = 'multicurrency';
		if (!MultiCurrency::getIdFromCode($db, 'USD')) {
			$currency = new MultiCurrency($db);
			$currency->code = 'USD';
			$currency->name = 'US Dollar';
			$this->assertGreaterThan(0, $currency->create($user), 'MultiCurrency::create failed: '.implode(',', $currency->errors));
		}

		$account = new Account($db);
		$account->fetch(self::$fkBankAccount);
		$account->sepa_charge_bearer = 'DEBT';
		$this->assertGreaterThan(0, $account->update($user), $account->errorsToString());

		try {
			$account->fetch(self::$fkBankAccount);
			$this->assertSame('DEBT', $account->getSepaChargeBearer());

			$this->setCompanyAddressForVersion9();
			$socid = $this->createSwissSupplier('BonVirementTest CompanyF', 'Rue du Lac 3', self::IBAN_CH);

			$facEUR = $this->createValidatedSupplierInvoice($socid, 100.0);
			$facUSD = $this->createValidatedSupplierInvoice($socid, 100.0, 'USD', 1.1);
			$demEURId = $this->createPaymentRequest($facEUR, 100.0);
			$demUSDId = $this->createPaymentRequest($facUSD, 100.0);

			$bon = new BonPrelevement($db);
			$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demEURId, $demUSDId), self::$fkBankAccount);
			$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));

			$xml = simplexml_load_file($bon->filename);
			$xml->registerXPathNamespace('ns', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09');
			$this->assertSame('SLEV', (string) $xml->xpath('//ns:PmtInf[ns:CdtTrfTxInf/ns:Amt/ns:InstdAmt/@Ccy="EUR"]/ns:ChrgBr')[0]);
			$this->assertSame('SEPA', (string) $xml->xpath('//ns:PmtInf[ns:CdtTrfTxInf/ns:Amt/ns:InstdAmt/@Ccy="EUR"]/ns:PmtTpInf/ns:SvcLvl/ns:Cd')[0], 'EUR to a Swiss IBAN from a French account stays a SEPA payment');
			$this->assertSame('DEBT', (string) $xml->xpath('//ns:PmtInf[ns:CdtTrfTxInf/ns:Amt/ns:InstdAmt/@Ccy="USD"]/ns:ChrgBr')[0]);
		} finally {
			$account->sepa_charge_bearer = 'SHAR';
			$account->update($user);
			if ($savmodmulticurrency === null) {
				unset($conf->modules['multicurrency']);
			} else {
				$conf->modules['multicurrency'] = $savmodmulticurrency;
			}
		}
	}

	/**
	 * testRequestWithoutCurrency
	 *
	 * A request made before the requests had a currency stays in the company currency, in the file and in the payment
	 * made when the order is credited.
	 *
	 * @return void
	 */
	public function testRequestWithoutCurrency()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$conf->modules['multicurrency'] = 'multicurrency';
		if (!MultiCurrency::getIdFromCode($db, 'USD')) {
			$currency = new MultiCurrency($db);
			$currency->code = 'USD';
			$currency->name = 'US Dollar';
			$this->assertGreaterThan(0, $currency->create($user), 'MultiCurrency::create failed: '.implode(',', $currency->errors));
		}

		try {
			$this->setCompanyAddressForVersion9();
			$socid = $this->createSwissSupplier('BonVirementTest CompanyG', 'Rue du Lac 4', self::IBAN_CH);

			$facUSD = $this->createValidatedSupplierInvoice($socid, 100.0, 'USD', 1.1);
			$demUSDId = $this->createPaymentRequest($facUSD, 100.0);
			$this->assertNotFalse($db->query("UPDATE ".MAIN_DB_PREFIX."prelevement_demande SET multicurrency_code = NULL, multicurrency_amount = NULL WHERE rowid = ".((int) $demUSDId)));

			$bon = new BonPrelevement($db);
			$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demUSDId), self::$fkBankAccount);
			$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));

			$xml = simplexml_load_file($bon->filename);
			$xml->registerXPathNamespace('ns', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09');
			$instdamt = $xml->xpath('//ns:InstdAmt');
			$this->assertCount(1, $instdamt);
			$this->assertSame(getDolCurrency(), (string) $instdamt[0]['Ccy']);
			$this->assertSame('100', (string) $instdamt[0]);

			$this->assertGreaterThan(0, $bon->fetch($bon->id));
			$this->assertGreaterThanOrEqual(0, $bon->set_infotrans($user, dol_now(), 2), (string) $bon->error);
			$this->assertGreaterThan(0, $bon->fetch($bon->id));
			$this->assertGreaterThanOrEqual(0, $bon->set_infocredit($user, dol_now()), (string) $bon->error);

			$facUSD->fetch($facUSD->id);
			$this->assertEquals(1, $facUSD->paid, 'The invoice must be paid by the 100 in company currency of the transfer');
			$this->assertEquals(0, (float) $facUSD->getRemainToPay());
		} finally {
			if ($savmodmulticurrency === null) {
				unset($conf->modules['multicurrency']);
			} else {
				$conf->modules['multicurrency'] = $savmodmulticurrency;
			}
		}
	}

	/**
	 * testDocumentCurrency
	 *
	 * Each transfer goes in the currency of its invoice: the SEPA payments in one block, the others in one block per
	 * currency with shared fees, and the payment made when the order is credited settles the invoice in its currency.
	 * A SEPA file (pain.001.001.03) refuses the invoices that are not in EUR.
	 *
	 * @return void
	 */
	public function testDocumentCurrency()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$conf->modules['multicurrency'] = 'multicurrency';
		if (!MultiCurrency::getIdFromCode($db, 'USD')) {
			$currency = new MultiCurrency($db);
			$currency->code = 'USD';
			$currency->name = 'US Dollar';
			$this->assertGreaterThan(0, $currency->create($user), 'MultiCurrency::create failed: '.implode(',', $currency->errors));
		}

		try {
			$this->setCompanyAddressForVersion9();
			$socid = $this->createSwissSupplier('BonVirementTest CompanyE', 'Rue du Lac 2', self::IBAN_CH);

			$facEUR = $this->createValidatedSupplierInvoice($socid, 100.0);
			$facUSD = $this->createValidatedSupplierInvoice($socid, 100.0, 'USD', 1.1);
			$demEURId = $this->createPaymentRequest($facEUR, 100.0);
			$demUSDId = $this->createPaymentRequest($facUSD, 100.0);

			$resql = $db->query("SELECT multicurrency_code, multicurrency_amount FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE rowid = ".((int) $demUSDId));
			$obj = $db->fetch_object($resql);
			$this->assertSame('USD', $obj->multicurrency_code);
			$this->assertEquals(110.0, (float) $obj->multicurrency_amount);

			$account = new Account($db);
			$account->ref = 'BONVIR-SPS9';
			$account->label = 'BonVirementTest pain.001.001.09';
			$account->country_id = 1;
			$account->date_solde = dol_now();
			$account->iban = 'FR7630001007941234567891058';
			$account->bic = self::BIC;
			$account->owner_name = 'TestCorp';
			$account->currency_code = 'EUR';
			$account->sepa_transfer_schema_version = '9';
			$this->assertGreaterThan(0, $account->create($user), $account->errorsToString());

			$bon = new BonPrelevement($db);
			$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demEURId, $demUSDId), $account->id);
			$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));
			$this->assertEquals(200.0, $bon->total, 'The order total stays in the company currency');

			$this->assertXmlValidAgainst($bon->filename, self::XSD_PAIN_001_V9);
			$this->assertXmlValidAgainst($bon->filename, self::XSD_PAIN_001_V9_CH);

			$xml = simplexml_load_file($bon->filename);
			$xml->registerXPathNamespace('ns', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09');
			$this->assertSame('210', (string) $xml->xpath('//ns:GrpHdr/ns:CtrlSum')[0]);
			$this->assertCount(2, $xml->xpath('//ns:PmtInf'));
			$this->assertSame('SLEV', (string) $xml->xpath('//ns:PmtInf[ns:CdtTrfTxInf/ns:Amt/ns:InstdAmt/@Ccy="EUR"]/ns:ChrgBr')[0]);
			$this->assertSame('SHAR', (string) $xml->xpath('//ns:PmtInf[ns:CdtTrfTxInf/ns:Amt/ns:InstdAmt/@Ccy="USD"]/ns:ChrgBr')[0]);
			$this->assertSame('110', (string) $xml->xpath('//ns:InstdAmt[@Ccy="USD"]')[0]);

			$this->assertGreaterThan(0, $bon->fetch($bon->id));
			$this->assertGreaterThanOrEqual(0, $bon->set_infotrans($user, dol_now(), 2), (string) $bon->error);
			$this->assertGreaterThan(0, $bon->fetch($bon->id));
			$this->assertGreaterThanOrEqual(0, $bon->set_infocredit($user, dol_now()), (string) $bon->error);

			$facUSD->fetch($facUSD->id);
			$this->assertEquals(1, $facUSD->paid, 'The invoice in USD must be paid by the 110 USD of the transfer');
			$this->assertEquals(0, (float) $facUSD->getRemainToPay(1));

			$facUSD2 = $this->createValidatedSupplierInvoice($socid, 100.0, 'USD', 1.1);
			$demUSD2Id = $this->createPaymentRequest($facUSD2, 100.0);
			$conf->global->PAYMENTBYBANKTRANSFER_SEPA_SCHEMA_VERSION = '3';
			$sepa = new BonPrelevement($db);
			$result = $sepa->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demUSD2Id), self::$fkBankAccount);
			$this->assertLessThan(0, $result, 'A SEPA file must refuse an invoice in USD');
			$this->assertArrayHasKey('currency'.$facUSD2->id, $sepa->invoice_in_error);
		} finally {
			if ($savmodmulticurrency === null) {
				unset($conf->modules['multicurrency']);
			} else {
				$conf->modules['multicurrency'] = $savmodmulticurrency;
			}
		}
	}

	/**
	 * testCreateForOneCurrency
	 *
	 * An order created for one currency takes only the selected requests in that currency, the others stay waiting.
	 * The order of a currency can be paid from a bank account in another currency.
	 * A request without currency is in the company currency.
	 *
	 * @return void
	 */
	public function testCreateForOneCurrency()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$conf->modules['multicurrency'] = 'multicurrency';
		if (!MultiCurrency::getIdFromCode($db, 'USD')) {
			$currency = new MultiCurrency($db);
			$currency->code = 'USD';
			$currency->name = 'US Dollar';
			$this->assertGreaterThan(0, $currency->create($user), 'MultiCurrency::create failed: '.implode(',', $currency->errors));
		}

		try {
			$this->setCompanyAddressForVersion9();
			$socid = $this->createSwissSupplier('BonVirementTest CompanyH', 'Rue du Lac 5', self::IBAN_CH);

			$facCompanyCurrency = $this->createValidatedSupplierInvoice($socid, 100.0);
			$facUSD = $this->createValidatedSupplierInvoice($socid, 100.0, 'USD', 1.1);
			$demCompanyCurrencyId = $this->createPaymentRequest($facCompanyCurrency, 100.0);
			$demUSDId = $this->createPaymentRequest($facUSD, 100.0);
			$db->query("UPDATE ".MAIN_DB_PREFIX."prelevement_demande SET multicurrency_code = NULL WHERE rowid = ".((int) $demCompanyCurrencyId));

			$bon = new BonPrelevement($db);
			$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demCompanyCurrencyId, $demUSDId), self::$fkBankAccount, 'supplier_invoice', 'USD');
			$this->assertSame(1, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));
			$account = new Account($db);
			$account->fetch(self::$fkBankAccount);
			$this->assertSame('EUR', $account->currency_code);
			$resql = $db->query("SELECT fk_bank_account FROM ".MAIN_DB_PREFIX."prelevement_bons WHERE rowid = ".((int) $bon->id));
			$this->assertEquals(self::$fkBankAccount, $db->fetch_object($resql)->fk_bank_account);
			$this->assertSame(array('110'), array_map('strval', simplexml_load_file($bon->filename)->xpath('//*[local-name()="InstdAmt"][@Ccy="USD"]')));
			$this->assertSame(array(), simplexml_load_file($bon->filename)->xpath('//*[local-name()="InstdAmt"][@Ccy!="USD"]'));

			$resql = $db->query("SELECT rowid, traite, fk_prelevement_bons FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE rowid IN (".((int) $demCompanyCurrencyId).", ".((int) $demUSDId).")");
			$requests = array();
			while ($obj = $db->fetch_object($resql)) {
				$requests[(int) $obj->rowid] = $obj;
			}
			$this->assertEquals(1, $requests[$demUSDId]->traite);
			$this->assertEquals($bon->id, $requests[$demUSDId]->fk_prelevement_bons);
			$this->assertEquals(0, $requests[$demCompanyCurrencyId]->traite, 'The request in another currency must stay waiting');

			$bonCompanyCurrency = new BonPrelevement($db);
			$result = $bonCompanyCurrency->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demCompanyCurrencyId), self::$fkBankAccount, 'supplier_invoice', getDolCurrency());
			$this->assertSame(1, $result, 'BonPrelevement::create() failed: '.$bonCompanyCurrency->error.' '.implode(', ', $bonCompanyCurrency->invoice_in_error));
		} finally {
			if ($savmodmulticurrency === null) {
				unset($conf->modules['multicurrency']);
			} else {
				$conf->modules['multicurrency'] = $savmodmulticurrency;
			}
		}
	}

	/**
	 * testSwissEURAccount
	 *
	 * A EUR account at PostFinance gets a pain.001.001.09 file whatever format it is set to. The EUR payment to a
	 * German IBAN is a SEPA payment with its service level, the one to a Swiss IBAN is a domestic payment without it,
	 * the service level is never on both levels, the category purpose of the setup stays at transaction level with the
	 * "SEPA file variant" option and the creditor address is structured.
	 *
	 * @return void
	 */
	public function testSwissEURAccount()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->setCompanyAddressForVersion9();
		$conf->global->PAYMENTBYBANKTRANSFER_SEPA_SCHEMA_VERSION = '3';
		$this->savedConstants['PAYMENTBYBANKTRANSFER_CUSTOM_CATEGORY_PURPOSE'] = $conf->global->PAYMENTBYBANKTRANSFER_CUSTOM_CATEGORY_PURPOSE ?? null;
		$conf->global->PAYMENTBYBANKTRANSFER_CUSTOM_CATEGORY_PURPOSE = 'SUPP';

		$account = new Account($db);
		$account->ref = 'BONVIR-PFEUR';
		$account->label = 'BonVirementTest PostFinance EUR';
		$account->country_id = 6;
		$account->date_solde = dol_now();
		$account->iban = self::IBAN_POSTFINANCE;
		$account->bic = 'POFICHBEXXX';
		$account->owner_name = 'TestCorp';
		$account->currency_code = 'EUR';
		$account->sepa_transfer_schema_version = '3';
		$this->assertGreaterThan(0, $account->create($user), $account->errorsToString());
		$this->assertSame('9', $account->getSepaTransferSchemaVersion());

		$socidDE = $this->createSwissSupplier('BonVirementTest CompanyDE', 'Hauptstrasse 5', self::IBAN_DE);
		$socidCH = $this->createSwissSupplier('BonVirementTest CompanyCH', 'Rue du Lac 5', self::IBAN_CH);

		foreach (array(0, 1) as $ptiinctti) {
			$account->pti_in_ctti = $ptiinctti;
			$this->assertGreaterThan(0, $account->update($user), $account->errorsToString());

			$demDEId = $this->createPaymentRequest($this->createValidatedSupplierInvoice($socidDE, 100.0), 100.0);
			$demCHId = $this->createPaymentRequest($this->createValidatedSupplierInvoice($socidCH, 200.0), 200.0);

			$bon = new BonPrelevement($db);
			$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demDEId, $demCHId), $account->id);
			$this->assertGreaterThanOrEqual(0, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));

			$this->assertXmlValidAgainst($bon->filename, self::XSD_PAIN_001_V9);
			$this->assertXmlValidAgainst($bon->filename, self::XSD_PAIN_001_V9_CH);

			$xml = simplexml_load_file($bon->filename);
			$xml->registerXPathNamespace('ns', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09');
			$pmtinfDE = '//ns:PmtInf[ns:CdtTrfTxInf/ns:CdtrAcct/ns:Id/ns:IBAN="'.self::IBAN_DE.'"]';
			$pmtinfCH = '//ns:PmtInf[ns:CdtTrfTxInf/ns:CdtrAcct/ns:Id/ns:IBAN="'.self::IBAN_CH.'"]';

			$this->assertCount(1, $xml->xpath($pmtinfDE.'//ns:SvcLvl[ns:Cd="SEPA"]'), 'pti_in_ctti='.$ptiinctti);
			$this->assertCount($ptiinctti ? 0 : 1, $xml->xpath($pmtinfDE.'/ns:PmtTpInf'), 'pti_in_ctti='.$ptiinctti);
			$this->assertSame('SLEV', (string) $xml->xpath($pmtinfDE.'/ns:ChrgBr')[0]);
			$this->assertCount(0, $xml->xpath($pmtinfCH.'//ns:SvcLvl'), 'pti_in_ctti='.$ptiinctti);
			$this->assertSame('SHAR', (string) $xml->xpath($pmtinfCH.'/ns:ChrgBr')[0]);
			$this->assertCount(0, $xml->xpath('//ns:InstrPrty'));
			$this->assertCount($ptiinctti ? 2 : 0, $xml->xpath('//ns:CdtTrfTxInf/ns:PmtTpInf/ns:CtgyPurp[ns:Cd="SUPP"]'), 'pti_in_ctti='.$ptiinctti);
			$this->assertCount(0, $xml->xpath('//ns:AdrLine'));
			$this->assertSame('Hauptstrasse 5', (string) $xml->xpath($pmtinfDE.'//ns:Cdtr/ns:PstlAdr/ns:StrtNm')[0]);
		}

		$fetched = new BonPrelevement($db);
		$this->assertGreaterThan(0, $fetched->fetch($bon->id));
		$fetched->filename = $bon->filename;
		$this->assertGreaterThanOrEqual(0, $fetched->generate('ALL', 0, 'bank-transfer', $account->id), (string) $fetched->error);

		$this->assertXmlValidAgainst($fetched->filename, self::XSD_PAIN_001_V9_CH);
		$xml = simplexml_load_file($fetched->filename);
		$xml->registerXPathNamespace('ns', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09');
		$pmtinfCH = '//ns:PmtInf[ns:CdtTrfTxInf/ns:CdtrAcct/ns:Id/ns:IBAN="'.self::IBAN_CH.'"]';
		$this->assertCount(0, $xml->xpath($pmtinfCH.'//ns:SvcLvl'), 'A file generated again from a fetched order keeps the CH payment domestic');
		$this->assertSame('SHAR', (string) $xml->xpath($pmtinfCH.'/ns:ChrgBr')[0]);
		$this->assertCount(0, $xml->xpath('//ns:AdrLine'));
	}

	/**
	 * testSplitProRata
	 *
	 * The amount debited for a currency is split between the documents pro rata to their amount, the last one takes the
	 * rounding remainder so the shares add up to the amount.
	 *
	 * @return void
	 */
	public function testSplitProRata()
	{
		$this->assertSame(array(11 => 33.33, 12 => 33.33, 13 => 33.34), BonPrelevement::splitProRata(100, array(11 => 10, 12 => 10, 13 => 10)));
		$this->assertSame(array(21 => 106.67, 22 => 213.33), BonPrelevement::splitProRata(320, array(21 => 110, 22 => 220)));
		$this->assertSame(array(31 => 650.0), BonPrelevement::splitProRata(650, array(31 => 700)));
	}

	/**
	 * testCreditWithExchangeDifference
	 *
	 * When the exchange difference is booked, crediting an order with transfers in USD from a EUR account needs the amount
	 * debited for them. It is split between the invoices pro rata to their USD amount and each payment gets its share,
	 * the invoice in EUR gets its own amount.
	 *
	 * @return void
	 */
	public function testCreditWithExchangeDifference()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$savmodmulticurrency = $conf->modules['multicurrency'] ?? null;
		$conf->modules['multicurrency'] = 'multicurrency';
		$this->savedConstants['ACCOUNTING_BOOK_EXCHANGE_DIFFERENCE'] = $conf->global->ACCOUNTING_BOOK_EXCHANGE_DIFFERENCE ?? null;
		$conf->global->ACCOUNTING_BOOK_EXCHANGE_DIFFERENCE = 1;
		if (!MultiCurrency::getIdFromCode($db, 'USD')) {
			$currency = new MultiCurrency($db);
			$currency->code = 'USD';
			$currency->name = 'US Dollar';
			$this->assertGreaterThan(0, $currency->create($user), 'MultiCurrency::create failed: '.implode(',', $currency->errors));
		}

		try {
			$this->setCompanyAddressForVersion9();
			$socid1 = $this->createSwissSupplier('BonVirementTest CompanyX1', 'Rue du Lac 3', self::IBAN_CH);
			$socid2 = $this->createSwissSupplier('BonVirementTest CompanyX2', 'Rue du Lac 4', self::IBAN_CH);

			$facUSD1 = $this->createValidatedSupplierInvoice($socid1, 100.0, 'USD', 1.1);
			$facUSD2 = $this->createValidatedSupplierInvoice($socid2, 200.0, 'USD', 1.1);
			$facEUR = $this->createValidatedSupplierInvoice($socid1, 50.0);
			$requests = array($this->createPaymentRequest($facUSD1, 100.0), $this->createPaymentRequest($facUSD2, 200.0), $this->createPaymentRequest($facEUR, 50.0));

			$account = new Account($db);
			$account->ref = 'BONVIR-XDIFF';
			$account->label = 'BonVirementTest exchange difference';
			$account->country_id = 1;
			$account->date_solde = dol_now();
			$account->iban = 'FR7630001007941234567891058';
			$account->bic = self::BIC;
			$account->owner_name = 'TestCorp';
			$account->currency_code = $conf->currency;
			$account->sepa_transfer_schema_version = '9';
			$this->assertGreaterThan(0, $account->create($user), $account->errorsToString());

			$bon = new BonPrelevement($db);
			$this->assertGreaterThanOrEqual(0, $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', $requests, $account->id), $bon->error.' '.implode(', ', $bon->invoice_in_error));
			$this->assertGreaterThan(0, $bon->fetch($bon->id));
			$this->assertEquals(array($conf->currency => 50.0, 'USD' => 330.0), $bon->getAmountsPerCurrency());
			$this->assertGreaterThanOrEqual(0, $bon->set_infotrans($user, dol_now(), 2), (string) $bon->error);
			$this->assertGreaterThan(0, $bon->fetch($bon->id));
			$this->assertGreaterThanOrEqual(0, $bon->set_infocredit($user, dol_now(), '', array('USD' => 320)), (string) $bon->error);

			$expected = array($facUSD1->id => array(-106.67, -6.67), $facUSD2->id => array(-213.33, -13.33), $facEUR->id => array(-50, 0));
			foreach ($expected as $facid => $amounts) {
				$resql = $db->query("SELECT b.rowid, b.amount FROM ".MAIN_DB_PREFIX."bank as b, ".MAIN_DB_PREFIX."paiementfourn as p, ".MAIN_DB_PREFIX."paiementfourn_facturefourn as pf WHERE b.rowid = p.fk_bank AND p.rowid = pf.fk_paiementfourn AND pf.fk_facturefourn = ".((int) $facid));
				$obj = $db->fetch_object($resql);
				$this->assertEquals($amounts[0], (float) $obj->amount, 'Amount debited for invoice '.$facid);
				$bankline = new AccountLine($db);
				$bankline->id = (int) $obj->rowid;
				$this->assertEquals($amounts[1], $bankline->getExchangeDifference(), 'Exchange difference of invoice '.$facid);
			}

			$facUSD3 = $this->createValidatedSupplierInvoice($socid1, 100.0, 'USD', 1.1);
			$bon2 = new BonPrelevement($db);
			$this->assertGreaterThanOrEqual(0, $bon2->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($this->createPaymentRequest($facUSD3, 100.0)), $account->id), (string) $bon2->error);
			$this->assertGreaterThan(0, $bon2->fetch($bon2->id));
			$this->assertGreaterThanOrEqual(0, $bon2->set_infotrans($user, dol_now(), 2), (string) $bon2->error);
			$this->assertGreaterThan(0, $bon2->fetch($bon2->id));
			$this->assertLessThan(0, $bon2->set_infocredit($user, dol_now()), 'The amount debited for the transfers in USD is required');
			$this->assertStringContainsString('USD', $bon2->error);
		} finally {
			if ($savmodmulticurrency === null) {
				unset($conf->modules['multicurrency']);
			} else {
				$conf->modules['multicurrency'] = $savmodmulticurrency;
			}
		}
	}

	/**
	 * testRequestInInvoiceCurrency
	 *
	 * A request typed in the invoice currency keeps that amount and gets its company currency amount with the invoice
	 * rate, the request of the whole remaining amount gets the remaining amount in the company currency.
	 *
	 * @return void
	 */
	public function testRequestInInvoiceCurrency()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$conf->global->WITHDRAW_STRICT_CHECK_AMOUNT = 1;
		$fac = $this->createValidatedSupplierInvoice(self::$socidA, 100.0, 'USD', 1.3);

		$this->assertEquals(1, $fac->demande_prelevement($user, 0, 'bank-transfer', 'supplier_invoice', 0, 0, 52.0), (string) $fac->error);
		$this->assertEquals(1, $fac->demande_prelevement($user, 0, 'bank-transfer', 'supplier_invoice', 0, 0, 78.0), (string) $fac->error);
		unset($conf->global->WITHDRAW_STRICT_CHECK_AMOUNT);

		$resql = $db->query("SELECT amount, multicurrency_code, multicurrency_amount FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_facture_fourn = ".((int) $fac->id)." ORDER BY rowid");
		$partial = $db->fetch_object($resql);
		$this->assertSame('USD', $partial->multicurrency_code);
		$this->assertEquals(52.0, (float) $partial->multicurrency_amount);
		$this->assertEquals(40.0, (float) $partial->amount);
		$balance = $db->fetch_object($resql);
		$this->assertEquals(78.0, (float) $balance->multicurrency_amount);
		$this->assertEquals(60.0, (float) $balance->amount);
	}

	/**
	 * testVersion9RefusesIncompleteAddress
	 *
	 * pain.001.001.09 needs the town and the country of every party: the order is not created and the error
	 * links to the edit page of the supplier to complete.
	 *
	 * @return void
	 */
	public function testVersion9RefusesIncompleteAddress()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->setCompanyAddressForVersion9();

		$facA = $this->createValidatedSupplierInvoice(self::$socidA, 100.0);
		$demAId = $this->createPaymentRequest($facA, 100.0);

		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demAId), self::$fkBankAccount);

		$this->assertLessThan(0, $result, 'The order must not be created when the address of a supplier has no town');
		$this->assertArrayHasKey('soc'.self::$socidA, $bon->invoice_in_error);
		$this->assertStringContainsString('/societe/card.php?socid='.self::$socidA.'&action=edit', $bon->invoice_in_error['soc'.self::$socidA]);
	}

	/**
	 * testQRIBANNeedsQRReference
	 *
	 * A QR-IBAN only accepts payments with a QR reference, whatever the file format.
	 *
	 * @return void
	 */
	public function testQRIBANNeedsQRReference()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$socidD = $this->createSwissSupplier('BonVirementTest CompanyD', 'Rue du Lac 1', self::QRIBAN_CH);
		$facD = $this->createValidatedSupplierInvoice($socidD, 250.0);
		$demDId = $this->createPaymentRequest($facD, 250.0);

		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($demDId), self::$fkBankAccount);

		$this->assertLessThan(0, $result, 'The order must not be created when an invoice paid to a QR-IBAN has no QR reference');
		$this->assertArrayHasKey('invoice'.$facD->id, $bon->invoice_in_error);
		$this->assertStringContainsString('/fourn/facture/card.php?facid='.$facD->id, $bon->invoice_in_error['invoice'.$facD->id]);
	}

	/**
	 * testExpenseReportCreditTransfer
	 *
	 * An approved expense report is requested, added to an order that pays the IBAN of its user, and is paid with a
	 * payment of expense report when the order is credited.
	 *
	 * @return void
	 */
	public function testExpenseReportCreditTransfer()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$employeeid = $this->createEmployeeWithBankAccount();
		$expensereport = $this->createExpenseReport($employeeid);
		$this->assertGreaterThan(0, $expensereport->setValidate($user), (string) $expensereport->error);
		$this->assertGreaterThan(0, $expensereport->setApproved($user), (string) $expensereport->error);

		$this->assertEquals(1, $expensereport->demande_prelevement($user, 600.0), (string) $expensereport->error);
		$this->assertSame(-4, $expensereport->demande_prelevement($user, 600.0), 'A second request must be refused while the first one is waiting');

		$resql = $db->query("SELECT rowid, amount, multicurrency_code, multicurrency_amount FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_expensereport = ".((int) $expensereport->id));
		$request = $db->fetch_object($resql);
		$this->assertEquals(600.0, (float) $request->amount);
		$this->assertSame($conf->currency, $request->multicurrency_code);
		$this->assertEquals(600.0, (float) $request->multicurrency_amount);

		$bon = new BonPrelevement($db);
		$this->assertEquals(1, $bon->nbOfInvoiceToPay('bank-transfer', 'expensereport'));
		$this->assertEquals(600.0, $bon->SommeAPrelever('bank-transfer', 'expensereport'));
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array((int) $request->rowid), self::$fkBankAccount, 'expensereport');
		$this->assertEquals(1, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));
		$this->assertEquals(array(self::IBAN_EMPLOYEE => 600.0), $this->parseSepaIbanAmounts($bon->filename));
		$this->assertEquals(1, $bon->checkIfExpenseReportBonPrelevement());
		$this->assertEquals(0, $bon->nbOfInvoiceToPay('bank-transfer', 'expensereport'));

		$this->assertGreaterThan(0, $bon->fetch($bon->id));
		$this->assertGreaterThanOrEqual(0, $bon->set_infotrans($user, dol_now(), 2), (string) $bon->error);
		$this->assertGreaterThan(0, $bon->fetch($bon->id));
		$this->assertGreaterThanOrEqual(0, $bon->set_infocredit($user, dol_now(), 'expensereport'), (string) $bon->error);

		$expensereport->fetch($expensereport->id);
		$this->assertEquals(1, $expensereport->paid);
		$this->assertEquals(ExpenseReport::STATUS_CLOSED, $expensereport->status);
		$resql = $db->query("SELECT amount, num_payment, fk_bank FROM ".MAIN_DB_PREFIX."payment_expensereport WHERE fk_expensereport = ".((int) $expensereport->id));
		$this->assertEquals(1, $db->num_rows($resql));
		$payment = $db->fetch_object($resql);
		$this->assertEquals(600.0, (float) $payment->amount);
		$this->assertSame($bon->ref, $payment->num_payment);
		$this->assertGreaterThan(0, (int) $payment->fk_bank);
	}

	/**
	 * testExpenseReportRequestNeedsApproval
	 *
	 * Only an approved expense report can be requested for a credit transfer.
	 *
	 * @return void
	 */
	public function testExpenseReportRequestNeedsApproval()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$expensereport = $this->createExpenseReport($this->createEmployeeWithBankAccount());
		$this->assertGreaterThan(0, $expensereport->setValidate($user), (string) $expensereport->error);

		$this->assertLessThan(0, $expensereport->demande_prelevement($user, 600.0));
	}

	/**
	 * testExpenseReportRequestAboveRemainToPay
	 *
	 * A credit transfer request cannot be higher than the remaining amount to pay of the expense report.
	 *
	 * @return void
	 */
	public function testExpenseReportRequestAboveRemainToPay()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$expensereport = $this->createExpenseReport($this->createEmployeeWithBankAccount());
		$this->assertGreaterThan(0, $expensereport->setValidate($user), (string) $expensereport->error);
		$this->assertGreaterThan(0, $expensereport->setApproved($user), (string) $expensereport->error);

		$this->assertSame(-4, $expensereport->demande_prelevement($user, 600.01));
		$this->assertSame(1, $expensereport->demande_prelevement($user, 600.0), (string) $expensereport->error);
	}

	/**
	 * testExpenseReportRequestWhileInOrder
	 *
	 * A request in a transfer order not credited yet is still pending: no new request until the order is credited.
	 *
	 * @return void
	 */
	public function testExpenseReportRequestWhileInOrder()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$expensereport = $this->createExpenseReport($this->createEmployeeWithBankAccount());
		$this->assertGreaterThan(0, $expensereport->setValidate($user), (string) $expensereport->error);
		$this->assertGreaterThan(0, $expensereport->setApproved($user), (string) $expensereport->error);

		$this->assertSame(1, $expensereport->demande_prelevement($user, 400.0), (string) $expensereport->error);
		$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_expensereport = ".((int) $expensereport->id));
		$requestid = (int) $db->fetch_object($resql)->rowid;
		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($requestid), self::$fkBankAccount, 'expensereport');
		$this->assertEquals(1, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));

		$this->assertEquals(400.0, $expensereport->getCreditTransferPendingAmount());
		$this->assertSame(-4, $expensereport->demande_prelevement($user, 600.0), 'The request in the order must be subtracted from the remain to pay');
		$this->assertSame(0, $expensereport->demande_prelevement($user, 200.0), 'A second request must be refused while the first one is in an order not credited');

		$this->assertGreaterThan(0, $bon->fetch($bon->id));
		$this->assertGreaterThanOrEqual(0, $bon->set_infotrans($user, dol_now(), 2), (string) $bon->error);
		$this->assertGreaterThan(0, $bon->fetch($bon->id));
		$this->assertGreaterThanOrEqual(0, $bon->set_infocredit($user, dol_now(), 'expensereport'), (string) $bon->error);

		$expensereport->fetch($expensereport->id);
		$this->assertEquals(0, $expensereport->getCreditTransferPendingAmount());
		$this->assertSame(-4, $expensereport->demande_prelevement($user, 200.01));
		$this->assertSame(1, $expensereport->demande_prelevement($user, 200.0), (string) $expensereport->error);
	}

	/**
	 * testExpenseReportRequestInForeignCurrency
	 *
	 * The request of an expense report in another currency than the company currency is refused when the employee has
	 * no bank account in this currency, else it is recorded in this currency with its company currency amount at the
	 * rate of the expense report.
	 *
	 * @return void
	 */
	public function testExpenseReportRequestInForeignCurrency()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$employeeid = $this->createEmployeeWithBankAccount();
		$expensereport = $this->createExpenseReportInForeignCurrency($employeeid);
		$foreigncurrency = $expensereport->multicurrency_code;

		$this->assertSame(-5, $expensereport->demande_prelevement($user, 660.0));
		$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_expensereport = ".((int) $expensereport->id));
		$this->assertEquals(0, $db->num_rows($resql));

		$this->addBankAccountToEmployee($employeeid, self::IBAN_CH, $foreigncurrency);
		$this->assertSame(-4, $expensereport->demande_prelevement($user, 660.01));
		$this->assertSame(1, $expensereport->demande_prelevement($user, 330.0), (string) $expensereport->error);

		$resql = $db->query("SELECT amount, multicurrency_code, multicurrency_amount FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_expensereport = ".((int) $expensereport->id));
		$request = $db->fetch_object($resql);
		$this->assertSame($foreigncurrency, $request->multicurrency_code);
		$this->assertEquals(330.0, (float) $request->multicurrency_amount);
		$this->assertEquals(300.0, (float) $request->amount);
		$this->assertEquals(330.0, $expensereport->getCreditTransferPendingAmount(1));
	}

	/**
	 * testExpenseReportCreditTransferInForeignCurrency
	 *
	 * An expense report in another currency than the company currency is sent in its currency to the bank account of
	 * the employee in this currency, and the order credited pays it in its currency.
	 *
	 * @return void
	 */
	public function testExpenseReportCreditTransferInForeignCurrency()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->setCompanyAddressForVersion9();
		$employeeid = $this->createEmployeeWithBankAccount();
		$this->assertTrue((bool) $db->query("UPDATE ".MAIN_DB_PREFIX."user SET town = 'Lausanne', fk_country = 6 WHERE rowid = ".((int) $employeeid)));
		$expensereport = $this->createExpenseReportInForeignCurrency($employeeid);
		$foreigncurrency = $expensereport->multicurrency_code;
		$this->addBankAccountToEmployee($employeeid, self::IBAN_CH, $foreigncurrency);
		$this->addBankAccountToEmployee($employeeid, self::IBAN_EMPLOYEE_2, $foreigncurrency);

		$this->assertSame(1, $expensereport->demande_prelevement($user, 660.0), (string) $expensereport->error);
		$resql = $db->query("SELECT rowid, amount FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_expensereport = ".((int) $expensereport->id));
		$request = $db->fetch_object($resql);
		$this->assertEquals(600.0, (float) $request->amount, 'The whole remaining amount in the company currency');

		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array((int) $request->rowid), self::$fkBankAccount, 'expensereport');
		$this->assertEquals(1, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));
		$this->assertEquals(600.0, (float) $bon->total, 'The order total stays in the company currency');
		$this->assertXmlValidAgainst($bon->filename, self::XSD_PAIN_001_V9);
		$xml = simplexml_load_file($bon->filename);
		$xml->registerXPathNamespace('ns', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09');
		$this->assertCount(1, $xml->xpath('//ns:CdtTrfTxInf'));
		$this->assertSame('660', (string) $xml->xpath('//ns:InstdAmt[@Ccy="'.$foreigncurrency.'"]')[0]);
		$this->assertSame(self::IBAN_CH, (string) $xml->xpath('//ns:CdtrAcct/ns:Id/ns:IBAN')[0]);

		$this->assertGreaterThan(0, $bon->fetch($bon->id));
		$this->assertGreaterThanOrEqual(0, $bon->set_infotrans($user, dol_now(), 2), (string) $bon->error);
		$this->assertGreaterThan(0, $bon->fetch($bon->id));
		$this->assertGreaterThanOrEqual(0, $bon->set_infocredit($user, dol_now(), 'expensereport'), (string) $bon->error);

		$expensereport->fetch($expensereport->id);
		$this->assertEquals(1, $expensereport->paid);
		$resql = $db->query("SELECT amount, multicurrency_amount, multicurrency_code FROM ".MAIN_DB_PREFIX."payment_expensereport WHERE fk_expensereport = ".((int) $expensereport->id));
		$payment = $db->fetch_object($resql);
		$this->assertEquals(600.0, (float) $payment->amount);
		$this->assertEquals(660.0, (float) $payment->multicurrency_amount);
		$this->assertSame($foreigncurrency, $payment->multicurrency_code);
	}

	/**
	 * testExpenseReportCreditWithExchangeDifference
	 *
	 * When the exchange difference is booked, crediting an order with an expense report in another currency than the
	 * bank account needs the amount debited for it. The payment is in the expense report currency, the bank line gets
	 * the amount debited and the exchange difference is booked.
	 *
	 * @return void
	 */
	public function testExpenseReportCreditWithExchangeDifference()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$this->savedConstants['ACCOUNTING_BOOK_EXCHANGE_DIFFERENCE'] = $conf->global->ACCOUNTING_BOOK_EXCHANGE_DIFFERENCE ?? null;
		$conf->global->ACCOUNTING_BOOK_EXCHANGE_DIFFERENCE = 1;
		$this->setCompanyAddressForVersion9();

		list($bon, $expensereport) = $this->createTransmittedOrderOfExpenseReportInForeignCurrency();
		$foreigncurrency = $expensereport->multicurrency_code;
		$this->assertEquals(array($foreigncurrency => 660.0), $bon->getAmountsPerCurrency('expensereport'));
		$this->assertGreaterThanOrEqual(0, $bon->set_infocredit($user, dol_now(), 'expensereport', array($foreigncurrency => 620)), (string) $bon->error);

		$expensereport->fetch($expensereport->id);
		$this->assertEquals(1, $expensereport->paid);
		$resql = $db->query("SELECT pe.amount, pe.multicurrency_amount, pe.multicurrency_code, b.rowid as bankid, b.amount as bankamount FROM ".MAIN_DB_PREFIX."payment_expensereport as pe, ".MAIN_DB_PREFIX."bank as b WHERE b.rowid = pe.fk_bank AND pe.fk_expensereport = ".((int) $expensereport->id));
		$payment = $db->fetch_object($resql);
		$this->assertEquals(600.0, (float) $payment->amount);
		$this->assertEquals(660.0, (float) $payment->multicurrency_amount);
		$this->assertSame($foreigncurrency, $payment->multicurrency_code);
		$this->assertEquals(-620.0, (float) $payment->bankamount);
		$bankline = new AccountLine($db);
		$bankline->id = (int) $payment->bankid;
		$this->assertEquals(-20.0, $bankline->getExchangeDifference());

		list($bon2) = $this->createTransmittedOrderOfExpenseReportInForeignCurrency();
		$this->assertLessThan(0, $bon2->set_infocredit($user, dol_now(), 'expensereport'), 'The amount debited for the transfer in '.$foreigncurrency.' is required');
		$this->assertStringContainsString($foreigncurrency, $bon2->error);
	}

	/**
	 * testExpenseReportCreditTransferToDefaultAccount
	 *
	 * An employee with several bank accounts is paid once, on its default bank account in the company currency.
	 *
	 * @return void
	 */
	public function testExpenseReportCreditTransferToDefaultAccount()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$employeeid = $this->createEmployeeWithBankAccount();
		$this->addBankAccountToEmployee($employeeid, self::IBAN_EMPLOYEE_2, getDolCurrency())->setAsDefault();
		$this->addBankAccountToEmployee($employeeid, self::IBAN_EMPLOYEE_3, (getDolCurrency() == 'EUR' ? 'CHF' : 'EUR'));
		$expensereport = $this->createExpenseReport($employeeid);
		$this->assertGreaterThan(0, $expensereport->setValidate($user), (string) $expensereport->error);
		$this->assertGreaterThan(0, $expensereport->setApproved($user), (string) $expensereport->error);
		$this->assertEquals(1, $expensereport->demande_prelevement($user, 600.0), (string) $expensereport->error);
		$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_expensereport = ".((int) $expensereport->id));
		$requestid = (int) $db->fetch_object($resql)->rowid;

		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($requestid), self::$fkBankAccount, 'expensereport');
		$this->assertEquals(1, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));
		$this->assertEquals(array(self::IBAN_EMPLOYEE_2 => 600.0), $this->parseSepaIbanAmounts($bon->filename));
		$this->assertSame(1, substr_count((string) file_get_contents($bon->filename), '<CdtTrfTxInf>'));
		$this->assertEquals(600.0, (float) $bon->total);
		$resql = $db->query("SELECT COUNT(*) as nb FROM ".MAIN_DB_PREFIX."prelevement_lignes WHERE fk_prelevement_bons = ".((int) $bon->id));
		$this->assertEquals(1, (int) $db->fetch_object($resql)->nb);
	}

	/**
	 * testSalaryCreditTransferToDefaultAccount
	 *
	 * A salary is paid once, on the default bank account of the employee in the company currency.
	 *
	 * @return void
	 */
	public function testSalaryCreditTransferToDefaultAccount()
	{
		global $conf,$user,$langs,$db;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		$db = $this->savdb;

		$employeeid = $this->createEmployeeWithBankAccount();
		$this->addBankAccountToEmployee($employeeid, self::IBAN_EMPLOYEE_3, (getDolCurrency() == 'EUR' ? 'CHF' : 'EUR'));
		$this->addBankAccountToEmployee($employeeid, self::IBAN_EMPLOYEE_2, getDolCurrency());

		$salary = new Salary($db);
		$salary->fk_user = $employeeid;
		$salary->label = 'BonVirementTest salary';
		$salary->amount = 1000;
		$salary->datesp = dol_now();
		$salary->dateep = dol_now();
		$this->assertGreaterThan(0, $salary->create($user), 'Salary::create() failed: '.$salary->error);
		$this->assertEquals(1, $salary->demande_prelevement($user, 1000.0, 'salaire', 'salaire'), (string) $salary->error);
		$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_salary = ".((int) $salary->id));
		$requestid = (int) $db->fetch_object($resql)->rowid;

		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($requestid), self::$fkBankAccount, 'salary');
		$this->assertEquals(1, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));
		$this->assertEquals(array(self::IBAN_EMPLOYEE => 1000.0), $this->parseSepaIbanAmounts($bon->filename));
		$this->assertSame(1, substr_count((string) file_get_contents($bon->filename), '<CdtTrfTxInf>'));
		$resql = $db->query("SELECT COUNT(*) as nb FROM ".MAIN_DB_PREFIX."prelevement_lignes WHERE fk_prelevement_bons = ".((int) $bon->id));
		$this->assertEquals(1, (int) $db->fetch_object($resql)->nb);
	}

	// ---------------------------------------------------------------------------
	// Private helpers
	// ---------------------------------------------------------------------------

	/**
	 * Creates a user with one bank account, the beneficiary of the credit transfers of its expense reports.
	 *
	 * @return int Row ID of the user
	 */
	private function createEmployeeWithBankAccount(): int
	{
		global $user, $db;

		$employee = new User($db);
		$employee->login = 'bonvirementtest'.uniqid();
		$employee->firstname = 'Test';
		$employee->lastname = 'Employee';
		$employeeid = (int) $employee->create($user);
		$this->assertGreaterThan(0, $employeeid, 'User::create() failed: '.$employee->error);

		$rib = new UserBankAccount($db);
		$rib->userid = $employeeid;
		$rib->iban = self::IBAN_EMPLOYEE;
		$rib->bic = self::BIC;
		$this->assertGreaterThan(0, $rib->create($user), 'UserBankAccount::create() failed: '.$rib->error);

		return $employeeid;
	}

	/**
	 * Creates an approved expense report of 600 in the company currency, 660 in a foreign currency at the rate 1.1.
	 *
	 * @param int $userid Row ID of the user the expense report is for
	 * @return ExpenseReport
	 */
	private function createExpenseReportInForeignCurrency(int $userid): ExpenseReport
	{
		global $conf, $user, $db;

		$expensereport = $this->createExpenseReport($userid);
		$this->assertGreaterThan(0, $expensereport->setValidate($user), (string) $expensereport->error);
		$this->assertGreaterThan(0, $expensereport->setApproved($user), (string) $expensereport->error);
		$foreigncurrency = ($conf->currency == 'EUR' ? 'CHF' : 'EUR');
		$this->assertTrue((bool) $db->query("UPDATE ".MAIN_DB_PREFIX."expensereport SET multicurrency_code = '".$foreigncurrency."', multicurrency_tx = 1.1, multicurrency_total_ttc = 660 WHERE rowid = ".((int) $expensereport->id)));
		$expensereport->fetch($expensereport->id);

		return $expensereport;
	}

	/**
	 * Creates a credit transfer order, set to transmitted, of an expense report in a foreign currency.
	 *
	 * @return array{0:BonPrelevement,1:ExpenseReport} The order and its expense report
	 */
	private function createTransmittedOrderOfExpenseReportInForeignCurrency(): array
	{
		global $user, $db;

		$employeeid = $this->createEmployeeWithBankAccount();
		$this->assertTrue((bool) $db->query("UPDATE ".MAIN_DB_PREFIX."user SET town = 'Lausanne', fk_country = 6 WHERE rowid = ".((int) $employeeid)));
		$expensereport = $this->createExpenseReportInForeignCurrency($employeeid);
		$this->addBankAccountToEmployee($employeeid, self::IBAN_CH, $expensereport->multicurrency_code);
		$this->assertSame(1, $expensereport->demande_prelevement($user, 660.0), (string) $expensereport->error);
		$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_expensereport = ".((int) $expensereport->id));
		$requestid = (int) $db->fetch_object($resql)->rowid;

		$bon = new BonPrelevement($db);
		$result = $bon->create('', '', 'real', 'ALL', 0, 0, 'bank-transfer', array($requestid), self::$fkBankAccount, 'expensereport');
		$this->assertEquals(1, $result, 'BonPrelevement::create() failed: '.$bon->error.' '.implode(', ', $bon->invoice_in_error));
		$this->assertGreaterThan(0, $bon->fetch($bon->id));
		$this->assertGreaterThanOrEqual(0, $bon->set_infotrans($user, dol_now(), 2), (string) $bon->error);
		$this->assertGreaterThan(0, $bon->fetch($bon->id));

		return array($bon, $expensereport);
	}

	/**
	 * Adds a bank account to a user.
	 *
	 * @param int    $userid   Row ID of the user
	 * @param string $iban     IBAN of the bank account
	 * @param string $currency Currency of the bank account
	 * @return UserBankAccount
	 */
	private function addBankAccountToEmployee(int $userid, string $iban, string $currency): UserBankAccount
	{
		global $user, $db;

		$rib = new UserBankAccount($db);
		$rib->userid = $userid;
		$rib->iban = $iban;
		$rib->bic = self::BIC;
		$rib->currency_code = $currency;
		$this->assertGreaterThan(0, $rib->create($user), 'UserBankAccount::create() failed: '.$rib->error);
		$rib->fetch($rib->id);

		return $rib;
	}

	/**
	 * Creates a draft expense report of 600 (5 lines of 120) for a user.
	 *
	 * @param int $userid Row ID of the user the expense report is for
	 * @return ExpenseReport
	 */
	private function createExpenseReport(int $userid): ExpenseReport
	{
		global $user, $db;

		$expensereport = new ExpenseReport($db);
		$expensereport->initAsSpecimen();
		$expensereport->status = ExpenseReport::STATUS_DRAFT;
		$expensereport->fk_user_author = $userid;
		$this->assertGreaterThan(0, $expensereport->create($user), 'ExpenseReport::create() failed: '.$expensereport->error);
		$expensereport->fetch($expensereport->id);

		return $expensereport;
	}

	/**
	 * Selects pain.001.001.09 and gives the company the town and country it needs, for the current test only.
	 *
	 * @return void
	 */
	private function setCompanyAddressForVersion9(): void
	{
		global $conf;

		$values = array(
			'PAYMENTBYBANKTRANSFER_SEPA_SCHEMA_VERSION' => '9',
			'MAIN_INFO_SOCIETE_TOWN' => 'Paris',
			'MAIN_INFO_SOCIETE_COUNTRY' => '1:FR:France',
		);
		foreach ($values as $name => $value) {
			$this->savedConstants[$name] = $conf->global->$name ?? null;
			$conf->global->$name = $value;
		}
	}

	/**
	 * Creates a Swiss supplier with a full address and a default bank account.
	 *
	 * @param string $name   Name of the supplier
	 * @param string $street Street address
	 * @param string $iban   IBAN of its default bank account
	 * @return int Row ID of the supplier
	 */
	private function createSwissSupplier(string $name, string $street, string $iban): int
	{
		global $user, $db;

		$soc = new Societe($db);
		$soc->name = $name;
		$soc->fournisseur = 1;
		$soc->code_fournisseur = -1;
		$soc->address = $street;
		$soc->zip = '1003';
		$soc->town = 'Lausanne';
		$soc->country_id = 6; // Switzerland
		$socid = (int) $soc->create($user);
		$this->assertGreaterThan(0, $socid, 'Societe::create() failed: '.$soc->error);

		$rib = new CompanyBankAccount($db);
		$rib->socid = $socid;
		$rib->type = 'ban';
		$rib->iban = $iban;
		$rib->bic = self::BIC_CH;
		$rib->default_rib = 1;
		$this->assertGreaterThan(0, $rib->create($user), 'CompanyBankAccount::create() failed: '.$rib->error);
		$rib->update($user);

		return $socid;
	}

	/**
	 * Creates and validates a supplier invoice for a given company and amount.
	 * The invoice contains a single service line at 0% VAT.
	 *
	 * @param int    $socid    Row ID of the third party
	 * @param float  $amount   Pre-tax amount of the line (= total incl. tax with 0% VAT)
	 * @param string $currency Currency of the invoice, '' for the company currency
	 * @param float  $rate     Rate of the currency of the invoice
	 * @return FactureFournisseur
	 */
	private function createValidatedSupplierInvoice(int $socid, float $amount, string $currency = '', float $rate = 1): FactureFournisseur
	{
		global $user, $db;

		$fac = new FactureFournisseur($db);
		$fac->socid = $socid;
		if ($currency) {
			$fac->multicurrency_code = $currency;
			$fac->multicurrency_tx = $rate;
		}
		$fac->date = dol_now();
		$fac->cond_reglement_code = 'RECEP';
		$fac->mode_reglement_code = 'VIR'; // bank transfer payment mode
		$fac->ref_supplier = 'SUPP-TEST-'.$socid.'-'.$amount.'-'.uniqid();

		$result = $fac->create($user);
		$this->assertGreaterThan(0, $result, 'FactureFournisseur::create() failed: '.$fac->error);

		// Service line at 0% VAT so total_ttc = $amount
		// Signature: addline(desc, pu, txtva, txlocaltax1, txlocaltax2, qty, ...)
		$fac->addline('Service test', $amount, 0, 0, 0, 1);

		$result = $fac->validate($user);
		$this->assertGreaterThanOrEqual(0, $result, 'FactureFournisseur::validate() failed: '.$fac->error);

		return $fac;
	}

	/**
	 * Creates a bank transfer payment request (demande_prelevement) for a validated supplier invoice.
	 * If $ribId is provided, the request stores that specific bank account in fk_societe_rib.
	 * Otherwise (ribId=0), the supplier's default bank account will be used.
	 *
	 * @param FactureFournisseur $fac    Validated supplier invoice
	 * @param float              $amount Requested amount
	 * @param int                $ribId  Row ID of the bank account to force (0 = use default)
	 * @return int Row ID of the created entry in llx_prelevement_demande
	 */
	private function createPaymentRequest(FactureFournisseur $fac, float $amount, int $ribId = 0): int
	{
		global $user, $db;

		// Insert a row in llx_prelevement_demande with fk_facture_fourn and fk_societe_rib = $ribId
		$result = $fac->demande_prelevement($user, $amount, 'bank-transfer', 'supplier_invoice', 0, $ribId);
		$this->assertEquals(1, $result, 'demande_prelevement() failed for invoice #'.$fac->id.': '.$fac->error);

		// Retrieve the row ID of the freshly inserted request
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."prelevement_demande WHERE fk_facture_fourn = ".((int) $fac->id)." AND traite = 0 ORDER BY rowid DESC LIMIT 1";
		$resql = $db->query($sql);
		$obj = $db->fetch_object($resql);
		$this->assertNotNull($obj, 'Payment request not found in DB for invoice #'.$fac->id);

		return (int) $obj->rowid;
	}

	/**
	 * Asserts that a generated SEPA XML file validates against the pain.001.001.03 XSD schema.
	 *
	 * @param string $filename Path to the SEPA XML file
	 * @return void
	 */
	private function assertSepaXmlValid(string $filename): void
	{
		$this->assertXmlValidAgainst($filename, self::XSD_PAIN_001);
	}

	/**
	 * Asserts that a generated XML file validates against an XSD schema.
	 *
	 * @param string $filename Path to the XML file
	 * @param string $xsd      Path to the XSD schema
	 * @return void
	 */
	private function assertXmlValidAgainst(string $filename, string $xsd): void
	{
		$this->assertFileExists($filename, 'SEPA XML file does not exist: '.$filename);
		$this->assertFileExists($xsd, 'XSD schema file not found: '.$xsd);

		$dom = new DOMDocument();
		$loaded = $dom->load($filename);
		$this->assertTrue($loaded, 'DOMDocument failed to load SEPA XML: '.$filename);

		libxml_use_internal_errors(true);
		$valid = $dom->schemaValidate($xsd);
		$errors = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors(false);

		$messages = array();
		foreach ($errors as $error) {
			$messages[] = trim($error->message).' (line '.$error->line.')';
		}
		$this->assertTrue($valid, 'SEPA XML does not validate against '.basename($xsd).': '.implode('; ', $messages));
	}

	/**
	 * Parses a generated SEPA pain.001 XML file and returns an associative
	 * array of IBAN => amount for each CdtTrfTxInf transaction element.
	 *
	 * @param string $filename Path to the SEPA XML file
	 * @return array<string,float> Array keyed by IBAN with transaction amount as value
	 */
	private function parseSepaIbanAmounts(string $filename): array
	{
		$this->assertFileExists($filename, 'SEPA XML file was not created: '.$filename);

		$xml = simplexml_load_file($filename);
		$this->assertNotFalse($xml, 'Failed to parse SEPA XML file: '.$filename);

		// Register the SEPA credit-transfer namespace (pain.001.001.03)
		$ns = 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.03';
		$xml->registerXPathNamespace('ns', $ns);

		$result = array();
		foreach ($xml->xpath('//ns:CdtTrfTxInf') as $txInf) {
			$txInf->registerXPathNamespace('ns', $ns);
			// Creditor IBAN (the supplier being paid)
			$ibanNodes = $txInf->xpath('ns:CdtrAcct/ns:Id/ns:IBAN');
			// Transaction amount (nested under Amt element in pain.001)
			$amountNodes = $txInf->xpath('ns:Amt/ns:InstdAmt');

			if (!empty($ibanNodes) && !empty($amountNodes)) {
				$iban   = (string) $ibanNodes[0];
				$amount = (float) $amountNodes[0];
				$result[$iban] = $amount;
			}
		}

		return $result;
	}
}
