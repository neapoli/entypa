<?php

namespace Drupal\entypa\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Ferie e permessi: i giorni usati e spettanti e le ultime istanze.
 *
 * Come nella bozza della Scrivania. I contatori li dà un modulo che
 * implementa hook_entypa_ferie_permessi(); finché non ce n'è uno, al loro
 * posto c'è «Servizio non attivo». Sotto, le ultime istanze presentate
 * dall'utente, con il loro stato.
 *
 * Lo stato è quello della colonna «Stato» delle istanze inviate, calcolato
 * dalla stessa funzione: sulla Scrivania e nell'elenco si legge la stessa
 * parola. Il riquadro si stampa solo per chi ha presentato almeno
 * un'istanza; per presentarne una nuova c'è l'azione rapida.
 *
 * @Block(
 *   id = "entypa_mie_istanze",
 *   admin_label = @Translation("Entýpa — le mie istanze"),
 *   category = @Translation("Entýpa")
 * )
 */
class MieIstanze extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected AccountInterface $utente,
    protected DateFormatterInterface $dateFormatter,
    protected ModuleHandlerInterface $moduleHandler,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
      $container->get('current_user'),
      $container->get('date.formatter'),
      $container->get('module_handler'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return ['voci_massime' => 4] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state) {
    $form['voci_massime'] = [
      '#type' => 'number',
      '#title' => $this->t('Numero di istanze mostrate'),
      '#default_value' => $this->configuration['voci_massime'],
      '#min' => 1,
      '#max' => 20,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state) {
    $this->configuration['voci_massime'] = max(1, (int) $form_state->getValue('voci_massime'));
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    $cache = ['max-age' => 0, 'contexts' => ['user']];
    if ($this->utente->isAnonymous()) {
      return ['#cache' => $cache];
    }

    // Le stesse istanze dell'elenco «Le mie istanze».
    $massime = max(1, (int) $this->configuration['voci_massime']);
    $invii = entypa_invii_utente($this->utente->id(), $massime);
    $totale = $invii['totale'];
    $deposito = $this->entityTypeManager->getStorage('webform_submission');
    $sids = $invii['sids'];

    $voci = [];
    foreach ($deposito->loadMultiple($sids) as $invio) {
      $sorgente = $invio->getSourceEntity();
      $stato = entypa_stato_istanza(
        (int) $invio->getElementData('richiesta_annullamento'),
        entypa_riga_istruttoria($invio->id())
      );
      $voci[] = [
        'titolo' => $sorgente ? $sorgente->label() : $invio->getWebform()->label(),
        'nota' => $this->dateFormatter->format($invio->getCreatedTime(), 'custom', 'j F Y'),
        'stato' => ['chiave' => $stato['chiave'], 'etichetta' => $this->t($stato['etichetta'])],
      ];
    }

    $tutte = Url::fromRoute('view.modulistica_online_istanze_inviate.page_1');

    $modulistica = Url::fromUserInput('/admin/modulistica-online');

    // Giorni e ore usati e spettanti, da chi li calcola.
    $contatori = [];
    foreach ($this->moduleHandler->invokeAll('entypa_ferie_permessi', [$this->utente]) as $voce) {
      $spettanti = (float) ($voce['spettanti'] ?? 0);
      $usati = (float) ($voce['usati'] ?? 0);
      $contatori[] = [
        'nome' => $voce['nome'] ?? '',
        'testo' => $this->t('@usati di @spettanti @unita', [
          '@usati' => $voce['usati'] ?? 0,
          '@spettanti' => $voce['spettanti'] ?? 0,
          '@unita' => $voce['unita'] ?? $this->t('giorni'),
        ]),
        'percentuale' => $spettanti > 0 ? (int) round(min(1, $usati / $spettanti) * 100) : 0,
      ];
    }

    return [
      '#theme' => 'entypa_riquadro_istanze',
      // Con il titolo del blocco nascosto, il riquadro lo stampa da sé con
      // l'anno scolastico e la legenda accanto, come nella bozza.
      '#titolo' => ($this->configuration['label_display'] ?? '') === '0'
        ? $this->t('@titolo @anno', ['@titolo' => $this->configuration['label'], '@anno' => $this->annoScolastico()])
        : '',
      '#contatori' => $contatori,
      '#titolo_elenco' => $this->t('Le mie istanze'),
      '#voci' => $voci,
      '#eccedenti' => max(0, $totale - count($voci)),
      '#tutte' => $tutte->access($this->utente) ? $tutte : NULL,
      '#testo_tutte' => $this->t('Tutte le mie istanze'),
      // Senza istanze il riquadro resta, e porta alla modulistica.
      '#vuoto' => $this->t('Non hai ancora inviato istanze.'),
      '#nuova' => $modulistica->access($this->utente) ? $modulistica : NULL,
      // La modulistica sta in fondo, accanto a «Tutte le mie istanze».
      '#nuova_in_piede' => TRUE,
      '#testo_nuova' => $this->t('Vai alla modulistica del personale'),
      '#attached' => ['library' => ['entypa/annullamento', 'entypa/scrivania']],
      '#cache' => $cache,
    ];
  }

  /**
   * L'anno scolastico in corso, nella forma breve «2026/27».
   *
   * Comincia il primo settembre.
   */
  private function annoScolastico(): string {
    // Nel fuso orario del sito, come ogni altra data della Scrivania.
    $adesso = time();
    $anno = (int) $this->dateFormatter->format($adesso, 'custom', 'Y')
      - ((int) $this->dateFormatter->format($adesso, 'custom', 'n') < 9 ? 1 : 0);
    return sprintf('%d/%02d', $anno, ($anno + 1) % 100);
  }

}
