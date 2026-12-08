<?php
/* Copyright (C) 2013-2014  Olivier Geffroy         <jeff@jeffinfo.com>
 * Copyright (C) 2013-2026  Alexandre Spangaro      <alexandre@inovea-conseil.com>
 * Copyright (C) 2014       Florian Henry           <florian.henry@open-concept.pro>
 * Copyright (C) 2019       Eric Seigne             <eric.seigne@cap-rel.fr>
 * Copyright (C) 2021-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024		MDW						<mdeweerd@users.noreply.github.com>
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
 */

/**
 * 	\file		htdocs/core/lib/accounting.lib.php
 * 	\ingroup	Accountancy (Double entries)
 * 	\brief		Library of accountancy functions
 */


/**
 *	Check if a value is empty with some options
 *
 * @author	Michael - https://www.php.net/manual/fr/function.empty.php#90767
 * @param	?mixed		$var			Value to test
 * @param	boolean     $allow_false 	Setting this to true will make the function consider a boolean value of false as NOT empty. This parameter is false by default.
 * @param	boolean     $allow_ws 		Setting this to true will make the function consider a string with nothing but white space as NOT empty. This parameter is false by default.
 * @return	boolean				  		True of False
 */
function is_empty($var, $allow_false = false, $allow_ws = false)
{
	if (is_null($var) || !isset($var) || ($allow_ws == false && trim($var) == "" && !is_bool($var)) || ($allow_false === false && $var === false) || (is_array($var) && empty($var))) {
		return true;
	}
	return false;
}

/**
 *	Prepare array with list of tabs
 *
 *	@param	AccountingAccount	$object		Accounting account
 *	@return	array<array{0:string,1:string,2:string}>	Array of tabs to show
 */
function accounting_prepare_head(AccountingAccount $object)
{
	global $langs, $conf;

	$h = 0;
	$head = array();

	$head[$h][0] = dolBuildUrl(DOL_URL_ROOT.'/accountancy/admin/card.php', ['id' => $object->id]);
	$head[$h][1] = $langs->trans("AccountAccounting");
	$head[$h][2] = 'card';
	$h++;

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	// $this->tabs = array('entity:+tabname:Title:@mymodule:/mymodule/mypage.php?id=__ID__'); to add new tab
	// $this->tabs = array('entity:-tabname); to remove a tab
	complete_head_from_modules($conf, $langs, $object, $head, $h, 'accounting_account');

	complete_head_from_modules($conf, $langs, $object, $head, $h, 'accounting_account', 'remove');

	return $head;
}

/**
 *	Prepare array with list of tabs for accounting transaction
 *
 *	@param	BookKeeping	$object		Bookkeeping
 *	@param	string		$mode		Mode _tmp if operation are drafted
 *	@param	string		$type		Type of list "sub" (for subsidiary list) or not
 *	@param	string		$backtopage Back to page (return on ledger by default)
 *	@return	array<array{0:string,1:string,2:string}>	Array of tabs to show
 */
function accounting_transaction_prepare_head(BookKeeping $object, $mode = '', $type = '', $backtopage = '/accountancy/bookkeeping/listbyaccount.php')
{
	global $langs, $conf;

	$h = 0;
	$head = array();

	$head[$h][0] = dolBuildUrl(DOL_URL_ROOT.'/accountancy/bookkeeping/card.php', ['piece_num' => $object->piece_num, 'mode' => $mode, 'type' => $type, 'backtopage' => $backtopage]);
	$head[$h][1] = $langs->trans("Transaction");
	$head[$h][2] = 'transaction';
	$h++;

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	// $this->tabs = array('entity:+tabname:Title:@mymodule:/mymodule/mypage.php?id=__ID__'); to add new tab
	// $this->tabs = array('entity:-tabname); to remove a tab
	complete_head_from_modules($conf, $langs, $object, $head, $h, 'accounting_transaction');

	complete_head_from_modules($conf, $langs, $object, $head, $h, 'accounting_transaction', 'remove');

	return $head;
}

/**
 *	Prepare array with list of tabs for accounting transaction template
 *
 *	@param	BookkeepingTemplate	$object		Bookkeeping template
 *	@return	array<array{0:string,1:string,2:string}>	Array of tabs to show
 */
function accountingTransactionTemplatePrepareHead(BookkeepingTemplate $object)
{
	global $langs, $conf;

	$h = 0;
	$head = array();

	$head[$h][0] = dolBuildUrl(DOL_URL_ROOT.'/accountancy/admin/template/card.php', ['id' => $object->id]);
	$head[$h][1] = $langs->trans("BookkeepingTemplate");
	$head[$h][2] = 'card';
	$h++;

	complete_head_from_modules($conf, $langs, $object, $head, $h, 'accounting_template_transaction');

	complete_head_from_modules($conf, $langs, $object, $head, $h, 'accounting_template_transaction', 'remove');

	return $head;
}

/**
 * Return accounting account without zero on the right
 *
 * @param 	string	$account		Accounting account
 * @return	string          		String without zero on the right
 */
function clean_account($account)
{
	$account = rtrim($account, "0");

	return $account;
}

/**
 * Return General accounting account with defined length (used for product and miscellaneous)
 *
 * @param 	string	$account		General accounting account
 * @return	string          		String with defined length
 */
function length_accountg($account)
{
	if ($account < 0 || is_empty($account)) {
		return '';
	}

	if (getDolGlobalString('ACCOUNTING_MANAGE_ZERO')) {
		return $account;
	}

	$g = getDolGlobalInt('ACCOUNTING_LENGTH_GACCOUNT');
	if (!is_empty($g)) {
		// Clean parameters
		$i = strlen($account);

		if ($i >= 1) {
			while ($i < $g) {
				$account .= '0';
				$i++;
			}

			return $account;
		} else {
			return $account;
		}
	} else {
		return $account;
	}
}

/**
 * Return Auxiliary accounting account of thirdparties with defined length
 *
 * @param 	string	$accounta		Auxiliary accounting account
 * @return	string          		String with defined length
 */
function length_accounta($accounta)
{
	global $conf;

	if ($accounta < 0 || is_empty($accounta)) {
		return '';
	}

	if (getDolGlobalString('ACCOUNTING_MANAGE_ZERO')) {
		return $accounta;
	}

	$a = getDolGlobalInt('ACCOUNTING_LENGTH_AACCOUNT');
	if (!is_empty($a)) {
		// Clean parameters
		$i = strlen($accounta);

		if ($i >= 1) {
			while ($i < $a) {
				$accounta .= '0';
				$i++;
			}

			return $accounta;
		} else {
			return $accounta;
		}
	} else {
		return $accounta;
	}
}

/**
 * Check if a general accounting account allows the use of an auxiliary account.
 *
 * @param DoliDB	$db					Database handler
 * @param string	$general_account	The general account number (optional if $general_account_id is used)
 * @param string	$auxiliary_account	The auxiliary account number
 * @param int		$general_account_id	Optional rowid of the general accounting account
 * @return bool True if the auxiliary account is allowed, false otherwise
 */
function checkGeneralAccountAllowsAuxiliary($db, $general_account, $auxiliary_account, $general_account_id = 0)
{
	global $conf;

	if (empty($auxiliary_account)) return true; // No check needed if no auxiliary account used

	// Build SQL to get general account info based on rowid or account number
	$sql = "SELECT rowid, account_number, centralized";
	$sql .= " FROM ".MAIN_DB_PREFIX."accounting_account";
	$sql .= " WHERE";
	if ($general_account_id > 0) {
		$sql .= " rowid = ".((int) $general_account_id);
	} else {
		$sql .= " account_number = '".$db->escape($general_account)."'";
	}
	$sql .= " AND entity = ". ((int) $conf->entity);
	$sql .= " AND fk_pcg_version IN (SELECT pcg_version FROM ".MAIN_DB_PREFIX."accounting_system WHERE rowid = ".((int) getDolGlobalInt('CHARTOFACCOUNTS')).")";

	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj && empty($obj->centralized)) {
			// Not a centralized account -> not allowed to use auxiliary
			return false;
		}
	}

	return true;
}

/**
 *	Show header of a page used to transfer/dispatch data in accounting
 *
 *	@param	string				$nom            Name of report
 *	@param 	string				$variant        Link for alternate report
 *	@param 	string				$period         Period of report
 *	@param 	string				$periodlink     Link to switch period
 *	@param 	string				$description    Description
 *	@param 	integer	            $builddate      Date of generation
 *	@param 	string				$exportlink     Link for export or ''
 *	@param	array<string,mixed>	$moreparam		Array with list of params to add into hidden fields of form
 *	@param	string				$calcmode		Calculation mode
 *  @param  string              $varlink        Add a variable into the address of the page
 *	@param	array<string,mixed>	$moreoptions	Array with list of params to add to table
 *	@return	void
 */
function journalHead($nom, $variant, $period, $periodlink, $description, $builddate, $exportlink = '', $moreparam = array(), $calcmode = '', $varlink = '', $moreoptions = array())
{
	global $langs;

	print "\n\n<!-- start banner journal -->\n";

	if (!is_empty($varlink)) {
		$varlink = '?'.$varlink;
	}

	$head = array();
	$h = 0;
	$head[$h][0] = $_SERVER["PHP_SELF"].$varlink;
	$head[$h][1] = $langs->trans("Journalization");
	$head[$h][2] = 'journal';

	print '<form method="POST" action="'.$_SERVER["PHP_SELF"].$varlink.'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';

	print dol_get_fiche_head($head, 'journal');

	foreach ($moreparam as $key => $value) {
		print '<input type="hidden" name="'.$key.'" value="'.$value.'">';
	}
	print '<table class="border centpercent tableforfield">';

	// Title
	print '<tr>';
	print '<td class="titlefieldcreate">'.$langs->trans("Name").'</td>';
	print '<td colspan="3">';
	print $nom;
	print '</td>';
	print '</tr>';

	// Calculation mode
	if ($calcmode) {
		print '<tr>';
		print '<td>'.$langs->trans("CalculationMode").'</td>';
		if (!$variant) {
			print '<td colspan="3">';
		} else {
			print '<td>';
		}
		print $calcmode;
		if ($variant) {
			print '</td><td colspan="2">'.$variant;
		}
		print '</td>';
		print '</tr>';
	}

	// Period of report
	print '<tr>';
	print '<td>'.$langs->trans("ReportPeriod").'</td>';
	if (!$periodlink) {
		print '<td colspan="3">';
	} else {
		print '<td>';
	}
	if ($period) {
		print $period;
	}
	if ($periodlink) {
		print '</td><td colspan="2">'.$periodlink;
	}
	print '</td>';
	print '</tr>';

	// Line description
	print '<tr>';
	print '<td>'.$langs->trans("ReportDescription").'</td>';
	print '<td colspan="3">'.$description.'</td>';
	print '</tr>';


	// more options
	foreach ($moreoptions as $key => $value) {
		print '<tr>';
		print '<td>'.$langs->trans($key).'</td>';
		print '<td colspan="3">'.$value.'</td>';
		print '</tr>';
	}

	print '</table>';

	print dol_get_fiche_end();

	print '<div class="center"><input type="submit" class="button" name="submit" value="'.$langs->trans("Refresh").'"></div>';

	print '</form>';

	print "\n<!-- end banner journal -->\n\n";
}

/**
 * Return Default dates for transfer based on periodicity option in accountancy setup
 *
 * @return array{date_start:int,date_end:int,pastmonthyear:int,pastmonth:int}	Dates of periodicity by default
 */
function getDefaultDatesForTransfer()
{
	global $db;

	$date_start = '';
	$date_end = '';
	$pastmonth = 0;
	$pastmonthyear = 0;

	// Period by default on transfer (0: previous month | 1: current month | 2: fiscal year)
	$periodbydefaultontransfer = getDolGlobalInt('ACCOUNTING_DEFAULT_PERIOD_ON_TRANSFER', 0);
	if ($periodbydefaultontransfer == 2) {	// fiscal year
		$sql = "SELECT date_start, date_end FROM ".MAIN_DB_PREFIX."accounting_fiscalyear";
		$sql .= " WHERE date_start < '".$db->idate(dol_now())."' AND date_end > '".$db->idate(dol_now())."'";
		$sql .= $db->plimit(1);
		$res = $db->query($sql);
		if ($db->num_rows($res) > 0) {
			$obj = $db->fetch_object($res);

			$date_start = $db->jdate($obj->date_start);
			$date_end = dol_get_last_hour($db->jdate($obj->date_end));
		} else {
			$month_start = getDolGlobalInt('SOCIETE_FISCAL_MONTH_START', 1);
			$year_start = (int) dol_print_date(dol_now(), '%Y');
			if ($month_start > (int) dol_print_date(dol_now(), '%m')) {
				$year_start -= 1;
			}
			$year_end = $year_start + 1;
			$month_end = $month_start - 1;
			if ($month_end < 1) {
				$month_end = 12;
				$year_end--;
			}
			$date_start = dol_mktime(0, 0, 0, $month_start, 1, $year_start);
			$lastday = dol_get_last_day($year_end, $month_end);
			$date_end = dol_mktime(23, 59, 59, $month_end, (int) dol_print_date($lastday, '%d'), $year_end);
		}
	} elseif ($periodbydefaultontransfer == 1) {	// current month
		$year_current = (int) dol_print_date(dol_now('gmt'), "%Y", 'gmt');
		$pastmonth = (int) dol_print_date(dol_now('gmt'), '%m', 'gmt');
		$pastmonthyear = $year_current;
		if ($pastmonth == 0) {
			$pastmonth = 12;
			$pastmonthyear--;
		}
	} else {	// previous month
		$year_current = (int) dol_print_date(dol_now('gmt'), "%Y", 'gmt');
		$pastmonth = (int) dol_print_date(dol_now('gmt'), '%m', 'gmt') - 1;
		$pastmonthyear = $year_current;
		if ($pastmonth == 0) {
			$pastmonth = 12;
			$pastmonthyear--;
		}
	}
	return array(
		'date_start' => $date_start,
		'date_end' => $date_end,
		'pastmonthyear' => $pastmonthyear,
		'pastmonth' => $pastmonth
	);
}

/**
 * 	Get current period of fiscal year?
 *
 * 	@param 	DoliDB		$db					Database handler
 * 	@param 	Conf		$conf				Config
 * 	@param 	?int 		$from_time			[=null] Get current time or set time to find fiscal period
 *	@param	'tzserver'|'gmt'	$gm			'gmt' => we return GMT timestamp (recommended), 'tzserver' => we return in the PHP server timezone
 * 	@param	int			$withenddateonly	Do not return period if end date is not defined
 * 	@return array{date_start:int,date_end:int}	Period of fiscal year : [date_start, date_end]
 */
function getCurrentPeriodOfFiscalYear($db, $conf, $from_time = null, $gm = 'tzserver', $withenddateonly = 1)
{
	$now = dol_now();
	$now_arr = dol_getdate($now);
	if ($from_time === null) {
		$from_time = $now;
	} else {
		$now_arr = dol_getdate($from_time);
	}

	include_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';

	// Take the first period found
	$sql  = "SELECT date_start, date_end FROM ".$db->prefix()."accounting_fiscalyear";
	$sql .= " WHERE date_start <= '".$db->idate($from_time, $gm)."'";
	if ($withenddateonly) {
		$sql .= " AND (date_end >= '".$db->idate($from_time, $gm)."')";
	} else {
		$sql .= " AND (date_end >= '".$db->idate($from_time, $gm)."' OR date_end IS NULL)";
	}
	//$sql .= " AND statut = 0"
	$sql .= " AND entity IN (".getEntity('accounting_fiscalyear').")";
	$sql .= $db->order('date_start', 'DESC');
	$sql .= $db->plimit(1);

	$res = $db->query($sql);

	if ($db->num_rows($res) > 0) {
		// If found
		$obj = $db->fetch_object($res);

		$date_start = $db->jdate($obj->date_start, $gm);
		$date_end = dol_get_last_hour($db->jdate($obj->date_end, $gm), $gm);
	} else {
		// If not found, we generate a period
		$month_start = 1;
		$conf_fiscal_month_start = getDolGlobalInt('SOCIETE_FISCAL_MONTH_START');
		if ($conf_fiscal_month_start >= 1 && $conf_fiscal_month_start <= 12) {
			$month_start = $conf_fiscal_month_start;
		}
		$year_start = $now_arr['year'];
		if ($conf_fiscal_month_start > $now_arr['mon']) {
			$year_start -= 1;
		}
		$year_end = $year_start + 1;
		$month_end = $month_start - 1;
		if ($month_end < 1) {
			$month_end = 12;
			$year_end--;
		}
		$date_start = dol_mktime(0, 0, 0, $month_start, 1, $year_start, $gm);
		$date_end = dol_get_last_day($year_end, $month_end, $gm);
	}

	return array(
		'date_start' => $date_start,
		'date_end' => $date_end,
	);
}

/**
 * Get next fiscal year period after a given date
 *
 * @param  DoliDB   $db             Database handler
 * @param  int      $after_date     Get fiscal period that starts after this date
 * @param  'tzserver'|'gmt' $gm     'gmt' => we return GMT timestamp, 'tzserver' => PHP server timezone
 * @return array{date_start:int,date_end:int}|null Period of next fiscal year or null if not found
 */
function getNextFiscalYear($db, $after_date, $gm = 'tzserver')
{
	// Find the fiscal year that starts strictly after the given date
	$sql = "SELECT date_start, date_end FROM ".$db->prefix()."accounting_fiscalyear";
	$sql .= " WHERE date_start > '".$db->idate($after_date, $gm)."'";
	$sql .= " AND entity IN (".getEntity('accounting_fiscalyear').")";
	$sql .= $db->order('date_start', 'ASC');  // Get the first one (earliest)
	$sql .= $db->plimit(1);

	$res = $db->query($sql);

	if ($res && $db->num_rows($res) > 0) {
		$obj = $db->fetch_object($res);

		$date_start = $db->jdate($obj->date_start, $gm);
		$date_end = $db->jdate($obj->date_end, $gm);  // Without dol_get_last_hour to avoid the bug

		return array(
			'date_start' => $date_start,
			'date_end' => $date_end,
		);
	}

	return null;  // No next fiscal year found
}

/**
 * Split an amount across the calendar years covered by the billed part of a service period, prorated on the number of days in each year.
 * The billed part starts after the part billed by previous documents, so a period billed in two halves puts the first half on the first days of the period.
 * The share of the document year is the amount minus the shares of the other years, so the shares always sum to the amount.
 *
 * @param	float	$amount			Amount to split
 * @param	string	$datestart		Start of the service period (YYYY-MM-DD, time is ignored)
 * @param	string	$dateend		End of the service period (YYYY-MM-DD, time is ignored)
 * @param	int		$docyear		Year of the document date
 * @param	float	$part			Part of the period billed by the amount (0.5 for half of it)
 * @param	float	$partbefore		Part of the period already billed by previous documents
 * @return	array<int,array{days:float,percent:float,amount:float}>	Shares per year, empty when the whole billed part is within the document year
 */
function accountingSplitAmountPerYear(float $amount, string $datestart, string $dateend, int $docyear, float $part = 1, float $partbefore = 0): array
{
	$utc = new DateTimeZone('UTC');
	$start = new DateTimeImmutable(substr($datestart, 0, 10), $utc);
	$end = new DateTimeImmutable(substr($dateend, 0, 10), $utc);
	if ($end < $start) {
		return array();
	}

	$totaldays = $start->diff($end)->days + 1;
	$billeddays = $part * $totaldays;
	$billedstart = min($partbefore, 1 - $part) * $totaldays;
	$billedend = $billedstart + $billeddays;
	$firstyear = (int) $start->format('Y');
	$lastyear = (int) $end->format('Y');
	$shares = array($docyear => array('days' => 0.0, 'percent' => 0.0, 'amount' => 0.0));
	$amountotheryears = 0.0;
	for ($year = $firstyear; $year <= $lastyear; $year++) {
		$yearstart = ($year == $firstyear ? 0 : $start->diff(new DateTimeImmutable($year.'-01-01', $utc))->days);
		$yearend = ($year == $lastyear ? $totaldays : $start->diff(new DateTimeImmutable($year.'-12-31', $utc))->days + 1);
		$days = round(min($billedend, $yearend) - max($billedstart, $yearstart), 2);
		if ($days <= 0) {
			continue;
		}
		$shares[$year] = array('days' => $days, 'percent' => round($days * 100 / $billeddays, 2), 'amount' => 0.0);
		if ($year != $docyear) {
			$shares[$year]['amount'] = (float) price2num($amount * $days / $billeddays, 'MT');
			$amountotheryears += $shares[$year]['amount'];
		}
	}
	if (count($shares) == 1) {
		return array();
	}
	$shares[$docyear]['amount'] = (float) price2num($amount - $amountotheryears, 'MT');
	ksort($shares);

	return $shares;
}

/**
 * Return the accounting lines of an invoice line whose service period overlaps several years, one per year with the line description, year, days and percentage as label.
 * The share of the document year stays on the account of the line, the shares of other years go to the given accounts with the account of the line and the year as subledger account (e.g. 6570-2028).
 *
 * @param	float	$amount					Amount of the invoice line
 * @param	string	$datestart				Start of the service period
 * @param	string	$dateend				End of the service period
 * @param	int		$docyear				Year of the document date
 * @param	string	$account				Account of the invoice line
 * @param	string	$previousyearsaccount	Account of the shares of previous years
 * @param	string	$nextyearsaccount		Account of the shares of next years
 * @param	string	$description			Description of the invoice line
 * @param	float	$part					Part of the period billed by the invoice line (0.5 for half of it)
 * @param	float	$partbefore				Part of the period already billed by previous invoices
 * @return	list<array{account:string,subledger:string,subledgeraccount:string,label:string,amount:float}>	Empty when the whole period is within the document year
 */
function accountingSplitLinesPerYear(float $amount, string $datestart, string $dateend, int $docyear, string $account, string $previousyearsaccount, string $nextyearsaccount, string $description, float $part = 1, float $partbefore = 0): array
{
	global $langs;

	$description = dol_substr(dol_string_nohtmltag($description, 1), 0, 64, 'UTF-8');
	$lines = array();
	foreach (accountingSplitAmountPerYear($amount, $datestart, $dateend, $docyear, $part, $partbefore) as $year => $share) {
		if ($share['amount'] == 0) {
			continue;
		}
		$label = $langs->transnoentities('AccrualShare', (string) $year, (string) $share['days'], (string) $share['percent']);
		if ($description !== '') {
			$label = $description.' - '.$label;
		}
		if ($year == $docyear) {
			$lines[] = array('account' => $account, 'subledger' => '', 'subledgeraccount' => '', 'label' => $label, 'amount' => $share['amount']);
		} else {
			$lines[] = array('account' => ($year < $docyear ? $previousyearsaccount : $nextyearsaccount), 'subledger' => $account.'-'.$year, 'subledgeraccount' => $account, 'label' => $label, 'amount' => $share['amount']);
		}
	}

	return $lines;
}

/**
 * Return whether an account is one of the accounts set to never be split across years, or a sub-account of one of them.
 *
 * @param	string	$account	Account number
 * @return	bool
 */
function accountingAccountIsExcludedFromSplit(string $account): bool
{
	foreach (explode(',', getDolGlobalString('ACCOUNTING_SPLIT_AMOUNT_EXCLUDED_ACCOUNTS')) as $excludedaccount) {
		if ($excludedaccount !== '' && str_starts_with($account, $excludedaccount)) {
			return true;
		}
	}

	return false;
}

/**
 * Return the part of an amount done by the end of a year, prorated on the days of its period.
 *
 * @param	float	$amount		Amount
 * @param	string	$datestart	Start of the period
 * @param	string	$dateend	End of the period, the period is the start date alone when it is before the start
 * @param	int		$year		Year
 * @return	float
 */
function accountingAmountDoneByEndOfYear(float $amount, string $datestart, string $dateend, int $year): float
{
	$utc = new DateTimeZone('UTC');
	$start = new DateTimeImmutable(substr($datestart, 0, 10), $utc);
	$end = max($start, new DateTimeImmutable(substr($dateend, 0, 10), $utc));
	$endofyear = new DateTimeImmutable($year.'-12-31', $utc);
	if ($start > $endofyear) {
		return 0.0;
	}
	if ($end <= $endofyear) {
		return $amount;
	}

	return (float) price2num($amount * ($start->diff($endofyear)->days + 1) / ($start->diff($end)->days + 1), 'MT');
}

/**
 * Return the amounts of an order left to invoice for a year and for the years after, the amount already invoiced covering the start of the order first, a negative invoiced amount counting as nothing invoiced.
 *
 * @param	float	$total		Total of the order
 * @param	float	$done		Part of the total done by the end of the year
 * @param	float	$invoiced	Amount already invoiced
 * @return	array{year:float,next:float}
 */
function accountingOrderAmountsLeftToInvoice(float $total, float $done, float $invoiced): array
{
	$invoiced = max(0.0, $invoiced);
	$year = max(0.0, (float) price2num($done - $invoiced, 'MT'));

	return array('year' => $year, 'next' => max(0.0, (float) price2num($total - $invoiced - $year, 'MT')));
}

/**
 * Split an amount on accounts prorated on a weight per account, the last account taking the rounding difference so the parts always sum to the amount.
 *
 * @param	float				$amount		Amount to split
 * @param	array<string,float>	$weights	Weight per account, with a positive sum
 * @return	array<string,float>
 */
function accountingProrateAmountOnAccounts(float $amount, array $weights): array
{
	$totalweight = array_sum($weights);
	$parts = array();
	$rest = $amount;
	foreach ($weights as $account => $weight) {
		$parts[$account] = (float) price2num($amount * $weight / $totalweight, 'MT');
		$rest -= $parts[$account];
	}
	$lastaccount = array_key_last($parts);
	$parts[$lastaccount] = (float) price2num($parts[$lastaccount] + $rest, 'MT');

	return $parts;
}

/**
 * Return the SQL selecting the ids of the invoices linked to an order, in either direction of the links.
 *
 * @param	DoliDB	$db				Database handler
 * @param	string	$orderidsql		SQL expression of the order id
 * @return	string
 */
function accountingOrderLinkedInvoicesSql(DoliDB $db, string $orderidsql): string
{
	$sql = "SELECT ee.fk_target FROM ".$db->prefix()."element_element as ee WHERE ee.sourcetype = 'commande' AND ee.fk_source = ".$orderidsql." AND ee.targettype = 'facture'";
	$sql .= " UNION SELECT ee.fk_source FROM ".$db->prefix()."element_element as ee WHERE ee.sourcetype = 'facture' AND ee.targettype = 'commande' AND ee.fk_target = ".$orderidsql;

	return $sql;
}

/**
 * Return whether deposits are booked on a deposit account, so they are no sale.
 *
 * @return	bool
 */
function accountingDepositsOnDepositAccount(): bool
{
	$account = getDolGlobalString('ACCOUNTING_ACCOUNT_CUSTOMER_DEPOSIT');

	return !empty($account) && $account != '-1';
}

/**
 * Return the SQL filter keeping the order lines that are sales, in a query on commandedet as cd.
 *
 * @return	string
 */
function accountingOrderSalesLinesSql(): string
{
	$sql = " AND COALESCE(cd.special_code, 0) <> 3";
	if (accountingDepositsOnDepositAccount()) {
		$sql .= " AND (cd.description IS NULL OR cd.description <> '(DEPOSIT)')";
	}

	return $sql;
}

/**
 * Return the sales amount of an order invoiced until the end of a year, with the credit notes and the replacements of its invoices.
 * An invoice linked to several orders is split on them prorated on their sales lines. Deposits are left out when they are booked on a deposit account.
 * An invoice abandoned or replaced after the end of the year still counts for that year.
 *
 * @param	DoliDB	$db				Database handler
 * @param	int		$orderid		Order id
 * @param	float	$ordertotal		Total of the sales lines of the order
 * @param	string	$amountfield	Field of the amounts, total_ht or multicurrency_total_ht
 * @param	string	$endofyear		End of the year (YYYY-12-31)
 * @return	?float					Null on SQL error
 */
function accountingOrderInvoicedAmount(DoliDB $db, int $orderid, float $ordertotal, string $amountfield, string $endofyear): ?float
{
	$linkedinvoice = array();
	$resql = $db->query(accountingOrderLinkedInvoicesSql($db, (string) $orderid));
	if (!$resql) {
		return null;
	}
	while ($obj = $db->fetch_object($resql)) {
		$linkedinvoice[(int) $obj->fk_target] = (int) $obj->fk_target;
	}
	if (empty($linkedinvoice)) {
		return 0.0;
	}
	$linkedinvoicesql = $db->sanitize(implode(',', array_keys($linkedinvoice)));

	$orderstotal = array();
	$sql = "SELECT l.fk_invoice, SUM(cd.".$amountfield.") as total";
	$sql .= " FROM (SELECT ee.fk_source as fk_order, ee.fk_target as fk_invoice FROM ".$db->prefix()."element_element as ee";
	$sql .= " WHERE ee.sourcetype = 'commande' AND ee.targettype = 'facture' AND ee.fk_target IN (".$linkedinvoicesql.")";
	$sql .= " UNION SELECT ee.fk_target, ee.fk_source FROM ".$db->prefix()."element_element as ee";
	$sql .= " WHERE ee.sourcetype = 'facture' AND ee.targettype = 'commande' AND ee.fk_source IN (".$linkedinvoicesql.")) as l";
	$sql .= " JOIN ".$db->prefix()."commandedet as cd ON cd.fk_commande = l.fk_order";
	$sql .= " WHERE 1 = 1".accountingOrderSalesLinesSql();
	$sql .= " GROUP BY l.fk_invoice";
	$resql = $db->query($sql);
	if (!$resql) {
		return null;
	}
	while ($obj = $db->fetch_object($resql)) {
		$orderstotal[(int) $obj->fk_invoice] = (float) $obj->total;
	}

	do {
		$sql = "SELECT f.rowid, f.fk_facture_source FROM ".$db->prefix()."facture as f";
		$sql .= " WHERE f.type = ".Facture::TYPE_REPLACEMENT." AND f.fk_facture_source IN (".$db->sanitize(implode(',', array_keys($linkedinvoice))).")";
		$sql .= " AND f.rowid NOT IN (".$db->sanitize(implode(',', array_keys($linkedinvoice))).")";
		$resql = $db->query($sql);
		if (!$resql) {
			return null;
		}
		$found = 0;
		while ($obj = $db->fetch_object($resql)) {
			$linkedinvoice[(int) $obj->rowid] = $linkedinvoice[(int) $obj->fk_facture_source];
			$found++;
		}
	} while ($found);
	$invoicesql = $db->sanitize(implode(',', array_keys($linkedinvoice)));

	$sql = "SELECT f.rowid, f.fk_facture_source, f.".$amountfield." as amount";
	if (accountingDepositsOnDepositAccount()) {
		$sql .= ", (SELECT SUM(fd.".$amountfield.") FROM ".$db->prefix()."facturedet as fd WHERE fd.fk_facture = f.rowid AND fd.description = '(DEPOSIT)') as deposit";
	}
	$sql .= " FROM ".$db->prefix()."facture as f";
	$sql .= " LEFT JOIN ".$db->prefix()."facture as fs ON fs.rowid = f.fk_facture_source";
	$sql .= " WHERE (f.rowid IN (".$invoicesql.") OR (f.type = ".Facture::TYPE_CREDIT_NOTE." AND f.fk_facture_source IN (".$invoicesql.")))";
	$sql .= " AND f.fk_statut > ".Facture::STATUS_DRAFT." AND f.datef <= '".$db->escape($endofyear)."'";
	$sql .= " AND NOT (f.fk_statut = ".Facture::STATUS_ABANDONED." AND COALESCE(f.close_code, '') IN ('".$db->escape(Facture::CLOSECODE_ABANDONED)."', '".$db->escape(Facture::CLOSECODE_REPLACED)."')";
	$sql .= " AND (f.date_closing IS NULL OR f.date_closing <= '".$db->escape($endofyear.' 23:59:59')."'))";
	if (accountingDepositsOnDepositAccount()) {
		$sql .= " AND f.type <> ".Facture::TYPE_DEPOSIT." AND (fs.type IS NULL OR fs.type <> ".Facture::TYPE_DEPOSIT.")";
	}
	$resql = $db->query($sql);
	if (!$resql) {
		return null;
	}
	$invoiced = 0.0;
	while ($obj = $db->fetch_object($resql)) {
		$invoiceid = $linkedinvoice[(int) $obj->rowid] ?? $linkedinvoice[(int) $obj->fk_facture_source];
		$invoiced += ((float) $obj->amount - (float) ($obj->deposit ?? 0)) * $ordertotal / $orderstotal[$invoiceid];
	}

	return (float) price2num($invoiced, 'MT');
}

/**
 * Return the rate of a currency on the last day of a year, the last one known by then, or 0 when there is none.
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$code	Currency code
 * @param	int		$year	Year
 * @return	?float			Null on SQL error
 */
function accountingCurrencyRateAtEndOfYear(DoliDB $db, string $code, int $year): ?float
{
	$sql = "SELECT mr.rate FROM ".$db->prefix()."multicurrency_rate as mr";
	$sql .= " JOIN ".$db->prefix()."multicurrency as m ON m.rowid = mr.fk_multicurrency";
	$sql .= " WHERE m.code = '".$db->escape($code)."' AND m.entity IN (".getEntity('multicurrency').")";
	$sql .= " AND mr.date_sync <= '".$db->escape($year.'-12-31 23:59:59')."'";
	$sql .= " ORDER BY mr.date_sync DESC";
	$sql .= $db->plimit(1);
	$resql = $db->query($sql);
	if (!$resql) {
		return null;
	}
	$obj = $db->fetch_object($resql);

	return ($obj ? (float) $obj->rate : 0.0);
}

/**
 * Return the open customer orders not fully invoiced at the end of a year, with the amounts invoiced by then, left to invoice in the year and left after it, and the sales accounts to credit with the amount of the year.
 * Amounts are in the company currency, converted at the rate of the end of the year (or the rate of the order when none is known) for an order in another currency.
 *
 * @param	DoliDB	$db		Database handler
 * @param	int		$year	Year
 * @return	list<array{id:int,ref:string,socid:int,name:string,date_order:string,date_delivery:?string,total:float,invoiced:float,year:float,next:float,credits:array<string,float>}>|int<-1,-1>	-1 on SQL error
 */
function accountingOrdersLeftToInvoice(DoliDB $db, int $year)
{
	global $conf, $mysoc;

	require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingaccount.class.php';
	require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
	require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
	require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
	require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

	$endofyear = $year.'-12-31';
	$amountfield = (isModEnabled('multicurrency') ? 'multicurrency_total_ht' : 'total_ht');
	$productalias = (getDolGlobalString('MAIN_PRODUCT_PERENTITY_SHARED') ? 'ppe' : 'p');
	$companyalias = (getDolGlobalString('MAIN_COMPANY_PERENTITY_SHARED') ? 'spe' : 's');

	$sql = "SELECT c.rowid, c.ref, c.date_commande, c.date_livraison, c.multicurrency_code, c.multicurrency_tx,";
	$sql .= " s.rowid as socid, s.nom as name, s.tva_intra, co.code as country_code, ".$companyalias.".accountancy_code_sell as company_code_sell";
	$sql .= " FROM ".$db->prefix()."commande as c";
	$sql .= " JOIN ".$db->prefix()."societe as s ON s.rowid = c.fk_soc";
	if (getDolGlobalString('MAIN_COMPANY_PERENTITY_SHARED')) {
		$sql .= " LEFT JOIN ".$db->prefix()."societe_perentity as spe ON spe.fk_soc = s.rowid AND spe.entity = ".((int) $conf->entity);
	}
	$sql .= " LEFT JOIN ".$db->prefix()."c_country as co ON co.rowid = s.fk_pays";
	$sql .= " WHERE c.entity IN (".getEntity('commande', 0).")";
	$sql .= " AND c.fk_statut IN (".Commande::STATUS_VALIDATED.", ".Commande::STATUS_SHIPMENTONPROCESS.", ".Commande::STATUS_CLOSED.")";
	$sql .= " AND c.date_commande <= '".$db->escape($endofyear)."'";
	$sql .= " AND (c.facture = 0 OR EXISTS (SELECT f.rowid FROM ".$db->prefix()."facture as f WHERE f.rowid IN (".accountingOrderLinkedInvoicesSql($db, 'c.rowid').") AND f.datef > '".$db->escape($endofyear)."'))";
	$sql .= " ORDER BY c.date_commande, c.ref";
	$resql = $db->query($sql);
	if (!$resql) {
		return -1;
	}
	$orders = array();
	while ($obj = $db->fetch_object($resql)) {
		$orders[] = $obj;
	}

	$accountingaccount = new AccountingAccount($db);
	$buyer = new Societe($db);
	$invoice = new Facture($db);
	$invoice->type = Facture::TYPE_STANDARD;
	$invoiceline = new FactureLigne($db);
	$rates = array();
	$rows = array();
	foreach ($orders as $order) {
		$buyer->country_code = (string) $order->country_code;
		$buyer->tva_intra = (string) $order->tva_intra;
		$buyer->code_compta_product = (string) $order->company_code_sell;

		$total = 0.0;
		$doneperaccount = array();
		$sql = "SELECT cd.".$amountfield." as total, cd.date_start, cd.date_end, cd.product_type, cd.tva_tx,";
		$sql .= " ".$productalias.".accountancy_code_sell, ".$productalias.".accountancy_code_sell_intra, ".$productalias.".accountancy_code_sell_export";
		$sql .= " FROM ".$db->prefix()."commandedet as cd";
		$sql .= " LEFT JOIN ".$db->prefix()."product as p ON p.rowid = cd.fk_product";
		if (getDolGlobalString('MAIN_PRODUCT_PERENTITY_SHARED')) {
			$sql .= " LEFT JOIN ".$db->prefix()."product_perentity as ppe ON ppe.fk_product = p.rowid AND ppe.entity = ".((int) $conf->entity);
		}
		$sql .= " WHERE cd.fk_commande = ".((int) $order->rowid).accountingOrderSalesLinesSql();
		$resql = $db->query($sql);
		if (!$resql) {
			return -1;
		}
		while ($line = $db->fetch_object($resql)) {
			$total += (float) $line->total;
			$datestart = $line->date_start ?: $order->date_commande;
			$dateend = $line->date_end ?: ($order->date_livraison ?: $datestart);
			$done = accountingAmountDoneByEndOfYear((float) $line->total, $datestart, $dateend, $year);
			if ($done == 0) {
				continue;
			}

			$product = new Product($db);
			$product->accountancy_code_sell = (string) $line->accountancy_code_sell;
			$product->accountancy_code_sell_intra = (string) $line->accountancy_code_sell_intra;
			$product->accountancy_code_sell_export = (string) $line->accountancy_code_sell_export;
			$invoiceline->product_type = (int) $line->product_type;
			$invoiceline->tva_tx = (float) $line->tva_tx;
			$codes = $accountingaccount->getAccountingCodeToBind($buyer, $mysoc, $product, $invoice, $invoiceline, array('dom' => 0, 'intra' => 0, 'export' => 0, 'thirdparty' => 0), 'customer');
			$account = (is_array($codes) ? (string) ($codes['code_t'] ?: ($codes['code_p'] ?: $codes['code_l'])) : '');
			$doneperaccount[$account] = ($doneperaccount[$account] ?? 0.0) + $done;
		}

		if ($total <= 0) {
			continue;
		}
		$invoiced = accountingOrderInvoicedAmount($db, (int) $order->rowid, $total, $amountfield, $endofyear);
		if ($invoiced === null) {
			return -1;
		}
		if ($total - $invoiced <= 0) {
			continue;
		}

		$rate = 1.0;
		if ($amountfield == 'multicurrency_total_ht' && $order->multicurrency_code != $conf->currency) {
			if (!isset($rates[$order->multicurrency_code])) {
				$rates[$order->multicurrency_code] = accountingCurrencyRateAtEndOfYear($db, $order->multicurrency_code, $year);
				if ($rates[$order->multicurrency_code] === null) {
					return -1;
				}
			}
			$rate = ($rates[$order->multicurrency_code] ?: (float) $order->multicurrency_tx);
		}

		$lefttoinvoice = accountingOrderAmountsLeftToInvoice((float) price2num($total / $rate, 'MT'), (float) price2num(array_sum($doneperaccount) / $rate, 'MT'), (float) price2num($invoiced / $rate, 'MT'));
		$rows[] = array(
			'id' => (int) $order->rowid,
			'ref' => $order->ref,
			'socid' => (int) $order->socid,
			'name' => $order->name,
			'date_order' => $order->date_commande,
			'date_delivery' => $order->date_livraison,
			'total' => (float) price2num($total / $rate, 'MT'),
			'invoiced' => (float) price2num($invoiced / $rate, 'MT'),
			'year' => $lefttoinvoice['year'],
			'next' => $lefttoinvoice['next'],
			'credits' => ($lefttoinvoice['year'] > 0 ? accountingProrateAmountOnAccounts($lefttoinvoice['year'], $doneperaccount) : array()),
		);
	}

	return $rows;
}

/**
 * Return whether the self-assessed VAT of a supplier invoice marked as reverse charge is booked.
 *
 * @param	int		$vatreversecharge	1 when the supplier invoice is marked as reverse charge
 * @return	bool
 */
function accountingVatReverseChargeIsBooked(int $vatreversecharge): bool
{
	global $mysoc;

	return ($mysoc->country_code == 'FR' || getDolGlobalString('ACCOUNTING_FORCE_ENABLE_VAT_REVERSE_CHARGE')) && $vatreversecharge == 1;
}

/**
 * Return the VAT rate and code to self-assess on a supplier invoice line with reverse charge: those of its product, or the default ones of the company when the line has no product.
 *
 * @param	?string	$productvatrate	VAT rate of the product of the line, null when the line has no product
 * @param	?string	$productvatcode	VAT code of the product of the line
 * @return	array{rate:string,code:string}
 */
function accountingReverseChargeVat(?string $productvatrate, ?string $productvatcode): array
{
	global $mysoc;

	if ($productvatrate !== null) {
		return array('rate' => $productvatrate, 'code' => (string) $productvatcode);
	}

	$defaultvat = (string) get_default_tva($mysoc, $mysoc);

	return array('rate' => (string) price2num(preg_replace('/\s*\(.*\)/', '', $defaultvat)), 'code' => (preg_match('/\((.*)\)/', $defaultvat, $reg) ? $reg[1] : ''));
}
