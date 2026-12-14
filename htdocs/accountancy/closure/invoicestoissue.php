<?php
/* Copyright (C) 2026		Maximilien Valenzano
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
 * \file		htdocs/accountancy/closure/invoicestoissue.php
 * \ingroup		Accountancy
 * \brief		Open customer orders left to invoice at the end of a year
 */

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/accounting.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formaccounting.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingaccount.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingjournal.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array("accountancy", "bills", "orders", "sendings"));

const INVOICES_TO_ISSUE_DOC_TYPE = 'invoicestoissue';

$action = GETPOST('action', 'aZ09');
$journalcode = GETPOST('code_journal', 'alpha');
$year = GETPOSTINT('year');
if ($year < 1000 || $year > 9999) {
	$year = (int) dol_print_date(dol_now(), '%Y');
}

if (!isModEnabled('accounting') || !isModEnabled('order')) {
	accessforbidden();
}
if ($user->socid > 0) {
	accessforbidden();
}
if (!$user->hasRight('accounting', 'mouvements', 'lire') || !$user->hasRight('commande', 'lire')) {
	accessforbidden();
}

$permissiontoadd = $user->hasRight('accounting', 'mouvements', 'creer');

$hookmanager->initHooks(array('accountancyinvoicestoissue'));

$rows = accountingOrdersLeftToInvoice($db, $year);
if (!is_array($rows)) {
	dol_print_error($db);
	exit;
}
$totalyear = array_sum(array_column($rows, 'year'));


/*
 * Actions
 */

if ($action == 'addentry' && $permissiontoadd) {
	$error = 0;
	$sql = "SELECT COUNT(*) as nb FROM (";
	$sql .= " SELECT rowid FROM ".$db->prefix()."accounting_bookkeeping WHERE doc_type = '".INVOICES_TO_ISSUE_DOC_TYPE."' AND doc_date = '".$db->escape($year.'-12-31')."' AND entity = ".((int) $conf->entity);
	$sql .= " UNION ALL SELECT rowid FROM ".$db->prefix()."accounting_bookkeeping_tmp WHERE doc_type = '".INVOICES_TO_ISSUE_DOC_TYPE."' AND doc_date = '".$db->escape($year.'-12-31')."' AND entity = ".((int) $conf->entity);
	$sql .= ") as entries";
	$resql = $db->query($sql);
	if (!$resql) {
		dol_print_error($db);
		exit;
	}
	if ($db->fetch_object($resql)->nb > 0) {
		setEventMessages($langs->trans('InvoicesToIssueEntryAlreadyExists', $year), null, 'errors');
		$error++;
	}
	if ($totalyear <= 0) {
		setEventMessages($langs->trans('NoRecordFound'), null, 'errors');
		$error++;
	}

	$journal = new AccountingJournal($db);
	if ($journal->fetch(0, $journalcode) <= 0 || $journal->nature != 1) {
		setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('Journal')), null, 'errors');
		$error++;
	}

	$accountinvoicestoissue = getDolGlobalString('ACCOUNTING_ACCOUNT_INVOICES_TO_ISSUE');
	$accountlabels = array();
	$accountingaccount = new AccountingAccount($db);
	foreach (array_merge(array($accountinvoicestoissue), ...array_map('array_keys', array_column($rows, 'credits'))) as $account) {
		$account = (string) $account;
		if (!isset($accountlabels[$account])) {
			$accountlabels[$account] = ($account !== '' && $accountingaccount->fetch(0, $account, true) > 0 ? $accountingaccount->label : null);
		}
	}
	if ($accountlabels[$accountinvoicestoissue] === null) {
		setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('ACCOUNTING_ACCOUNT_INVOICES_TO_ISSUE')), null, 'errors');
		$error++;
	}
	foreach ($rows as $row) {
		foreach (array_keys($row['credits']) as $account) {
			if ($accountlabels[(string) $account] === null) {
				setEventMessages($langs->trans('InvoicesToIssueSalesAccountMissing', $row['ref'], (string) $account), null, 'errors');
				$error++;
			}
		}
	}

	if (!$error) {
		$bookkeeping = new BookKeeping($db);
		$piecenum = (int) $bookkeeping->getNextNumMvt('_tmp');
		$bookkeeping->doc_date = dol_mktime(0, 0, 0, 12, 31, $year);
		$ref = $bookkeeping->getNextNumRef();

		$db->begin();
		foreach ($rows as $row) {
			$lines = array(array('account' => $accountinvoicestoissue, 'amount' => $row['year']));
			foreach ($row['credits'] as $account => $amount) {
				$lines[] = array('account' => (string) $account, 'amount' => -$amount);
			}
			foreach ($lines as $line) {
				if ($line['amount'] == 0) {
					continue;
				}
				$bookkeeping = new BookKeeping($db);
				$bookkeeping->doc_date = dol_mktime(0, 0, 0, 12, 31, $year);
				$bookkeeping->doc_type = INVOICES_TO_ISSUE_DOC_TYPE;
				$bookkeeping->doc_ref = $langs->transnoentitiesnoconv('InvoicesToIssue').' '.$year;
				$bookkeeping->ref = $ref;
				$bookkeeping->piece_num = $piecenum;
				$bookkeeping->code_journal = $journal->code;
				$bookkeeping->journal_label = $journal->label;
				$bookkeeping->fk_doc = 0;
				$bookkeeping->fk_docdet = 0;
				$bookkeeping->numero_compte = $line['account'];
				$bookkeeping->label_compte = (string) $accountlabels[$line['account']];
				$bookkeeping->label_operation = $row['ref'].' - '.$row['name'];
				$bookkeeping->debit = max(0.0, $line['amount']);
				$bookkeeping->credit = max(0.0, -$line['amount']);
				$bookkeeping->montant = abs($line['amount']);
				$bookkeeping->amount = $bookkeeping->montant;
				$bookkeeping->sens = ($line['amount'] > 0 ? 'D' : 'C');
				if ($bookkeeping->createStd($user, 0, '_tmp') < 0) {
					setEventMessages($bookkeeping->error, $bookkeeping->errors, 'errors');
					$error++;
					break 2;
				}
			}
		}

		if (!$error) {
			$db->commit();
			header('Location: '.DOL_URL_ROOT.'/accountancy/bookkeeping/card.php?piece_num='.$piecenum.'&mode=_tmp');
			exit;
		}
		$db->rollback();
	}
}


/*
 * View
 */

$formaccounting = new FormAccounting($db);
$formother = new FormOther($db);
$orderstatic = new Commande($db);
$companystatic = new Societe($db);

llxHeader('', $langs->trans("InvoicesToIssue"), '', '', 0, 0, '', '', '', 'mod-accountancy page-closure-invoicestoissue');

print load_fiche_titre($langs->trans("InvoicesToIssue"), '', 'title_accountancy');

print '<span class="opacitymedium">'.$langs->trans("InvoicesToIssueDesc", dol_print_date(dol_mktime(0, 0, 0, 12, 31, $year), 'day')).'</span><br><br>';

print '<form method="GET" action="'.$_SERVER["PHP_SELF"].'">';
print $langs->trans("Year").' '.$formother->selectyear($year, 'year', 0, 5, 1);
print ' <input type="submit" class="button small" value="'.$langs->trans("Refresh").'">';
print '</form><br>';

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans("Order").'</td>';
print '<td>'.$langs->trans("Customer").'</td>';
print '<td class="center">'.$langs->trans("OrderDate").'</td>';
print '<td class="center">'.$langs->trans("DeliveryDate").'</td>';
print '<td class="right">'.$langs->trans("AmountHT").'</td>';
print '<td class="right">'.$langs->trans("AmountInvoiced").'</td>';
print '<td class="right">'.$langs->trans("LeftToInvoiceInYear", $year).'</td>';
print '<td class="right">'.$langs->trans("LeftToInvoiceAfterYear", $year).'</td>';
print '</tr>';

$totals = array('total' => 0.0, 'invoiced' => 0.0, 'year' => 0.0, 'next' => 0.0);
foreach ($rows as $row) {
	$orderstatic->id = $row['id'];
	$orderstatic->ref = $row['ref'];
	$companystatic->id = $row['socid'];
	$companystatic->name = $row['name'];

	print '<tr class="oddeven">';
	print '<td class="nowraponall">'.$orderstatic->getNomUrl(1).'</td>';
	print '<td class="tdoverflowmax200">'.$companystatic->getNomUrl(1, 'customer').'</td>';
	print '<td class="center">'.dol_print_date($db->jdate($row['date_order']), 'day').'</td>';
	print '<td class="center">'.dol_print_date($db->jdate($row['date_delivery']), 'day').'</td>';
	foreach (array_keys($totals) as $key) {
		print '<td class="right nowraponall amount">'.price($row[$key]).'</td>';
		$totals[$key] += $row[$key];
	}
	print '</tr>';
}

if (empty($rows)) {
	print '<tr class="oddeven"><td colspan="8"><span class="opacitymedium">'.$langs->trans("NoRecordFound").'</span></td></tr>';
} else {
	print '<tr class="liste_total">';
	print '<td colspan="4">'.$langs->trans("Total").'</td>';
	foreach ($totals as $amount) {
		print '<td class="right nowraponall amount">'.price($amount).'</td>';
	}
	print '</tr>';
}

print '</table>';
print '</div>';

if ($permissiontoadd && $totalyear > 0) {
	print '<br><form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="addentry">';
	print '<input type="hidden" name="year" value="'.$year.'">';
	print $langs->trans("Journal").' '.$formaccounting->select_journal($journalcode, 'code_journal', 1, 0, 1, 1);
	print ' <input type="submit" class="button" value="'.$langs->trans("CreateInvoicesToIssueEntry", $year).'">';
	print '</form>';
}

llxFooter();
$db->close();
