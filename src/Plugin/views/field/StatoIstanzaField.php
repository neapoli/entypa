<?php

namespace Drupal\entypa\Plugin\views\field;

use Drupal\Core\Render\Markup;
use Drupal\entypa\RigaIstanza;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * A che punto è l'istanza.
 *
 * Senza Entýpa — Praxis il sito non segue l'istruttoria — se ne occupa il
 * gestionale della scuola — e può dire solo se l'istanza è stata inviata,
 * se ne è stato chiesto l'annullamento o se è stata annullata. Con praxis
 * installato il racconto si allunga fino all'elaborazione.
 *
 * @ViewsField("entypa_stato")
 */
class StatoIstanzaField extends FieldPluginBase {

  use RigaIstanza;

  /**
   * Le colonne dell'istruttoria che servono a determinare lo stato.
   */
  const COLONNE = [
    'protocollo_stato',
    'concedibile_stato',
    'visto_referente_stato',
    'visto_dsga_stato',
    'visto_stato',
    'evaso_data',
    'annullato_data',
    'elaborato_data',
  ];

  /**
   * {@inheritdoc}
   */
  public function query() {
    $this->giungiDatoInvio('richiesta_annullamento');
    $this->giungiIstruttoria(self::COLONNE);
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    [$testo, $classe] = $this->stato($values);

    return [
      '#markup' => Markup::create(sprintf(
        '<span class="entypa-stato %s">%s</span>',
        $classe,
        $this->t($testo)
      )),
      '#attached' => ['library' => ['entypa/annullamento']],
    ];
  }

  /**
   * Determina lo stato dell'istanza.
   *
   * La regola sta in entypa_stato_istanza(), condivisa con la Scrivania.
   *
   * @param \Drupal\views\ResultRow $values
   *   La riga di risultato.
   *
   * @return array
   *   Etichetta e classe.
   */
  protected function stato(ResultRow $values) {
    $riga = [];
    foreach (self::COLONNE as $colonna) {
      $riga[$colonna] = $this->valoreEntypa($values, 'praxis_' . $colonna);
    }

    $stato = entypa_stato_istanza(
      (int) $this->valoreEntypa($values, 'richiesta_annullamento', 0),
      $riga,
      $this->conIstruttoria()
    );

    return [$stato['etichetta'], 'entypa-stato--' . $stato['chiave']];
  }

}
