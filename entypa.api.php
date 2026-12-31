<?php

/**
 * @file
 * Gli hook di Entýpa.
 */

use Drupal\Core\Session\AccountInterface;

/**
 * I contatori di ferie e permessi di un utente, per la Scrivania.
 *
 * Il riquadro «Ferie e permessi» li mostra con una barra, come nella bozza;
 * se nessun modulo li dà, al loro posto c'è «Servizio non attivo».
 *
 * @param \Drupal\Core\Session\AccountInterface $account
 *   Chi guarda la Scrivania.
 *
 * @return array
 *   Voci con nome, usati, spettanti e unita (per esempio 'giorni', 'ore').
 */
function hook_entypa_ferie_permessi(AccountInterface $account): array {
  return [
    ['nome' => t('Ferie'), 'usati' => 9, 'spettanti' => 32, 'unita' => t('giorni')],
    ['nome' => t('Permessi brevi'), 'usati' => 6, 'spettanti' => 36, 'unita' => t('ore')],
  ];
}
