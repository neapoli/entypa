<?php

namespace Drupal\entypa_praxis\Plugin\Block;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Le istanze ancora in istruttoria, le più recenti per prime.
 *
 * Lo vede chi può aprire la gestione delle istanze: la Scrivania non allarga
 * chi vede che cosa. Sono in istruttoria le istanze né evase né annullate;
 * quelle di cui il dipendente ha chiesto l'annullamento si segnalano, perché
 * aspettano una risposta.
 *
 * @Block(
 *   id = "entypa_praxis_da_esaminare",
 *   admin_label = @Translation("Entýpa — istanze da esaminare"),
 *   category = @Translation("Entýpa")
 * )
 */
class IstanzeDaEsaminare extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * La pagina della gestione delle istanze.
   */
  const GESTIONE = 'view.admin_entypa_praxis.page_1';

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected Connection $database,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected AccountInterface $utente,
    protected DateFormatterInterface $dateFormatter,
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
      $container->get('database'),
      $container->get('entity_type.manager'),
      $container->get('current_user'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return ['voci_massime' => 5] + parent::defaultConfiguration();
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
      '#max' => 50,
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
  protected function blockAccess(AccountInterface $account) {
    return AccessResult::allowedIf(Url::fromRoute(self::GESTIONE)->access($account))
      ->cachePerPermissions()
      ->cachePerUser();
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    $cache = ['max-age' => 0, 'contexts' => ['user']];

    $query = $this->database->select('entypa_praxis', 'x');
    $query->join('webform_submission', 'w', 'w.sid = x.submission_id');
    $query->fields('x', ['submission_id', 'richiesta_annullamento']);
    $query->isNull('x.evaso_data');
    $query->isNull('x.annullato_data');
    $query->condition('w.in_draft', 0);
    $query->orderBy('w.created', 'DESC');

    $totale = (int) (clone $query)->countQuery()->execute()->fetchField();

    $massime = max(1, (int) $this->configuration['voci_massime']);
    $righe = $query->range(0, $massime)->execute()->fetchAllKeyed();
    $invii = $this->entityTypeManager->getStorage('webform_submission')->loadMultiple(array_keys($righe));

    $voci = [];
    foreach ($righe as $sid => $annullamento) {
      if (!isset($invii[$sid])) {
        continue;
      }
      $invio = $invii[$sid];
      $sorgente = $invio->getSourceEntity();
      $autore = $invio->getOwner();
      $voce = [
        'titolo' => $sorgente ? $sorgente->label() : $invio->getWebform()->label(),
        'nota' => $this->t('@chi · @data', [
          '@chi' => $autore ? $autore->getDisplayName() : $this->t('Utente non più presente'),
          '@data' => $this->dateFormatter->format($invio->getCreatedTime(), 'custom', 'j') . ' '
            . mb_strtolower($this->dateFormatter->format($invio->getCreatedTime(), 'custom', 'F')),
        ]),
      ];
      if ((int) $annullamento === 1) {
        $voce['stato'] = ['chiave' => 'richiesto', 'etichetta' => $this->t('annullamento richiesto')];
      }
      $voci[] = $voce;
    }

    return [
      '#theme' => 'entypa_riquadro_istanze',
      '#titolo' => $this->configuration['label'] ?: $this->t('Istanze da esaminare'),
      '#voci' => $voci,
      '#totale' => $totale,
      '#eccedenti' => max(0, $totale - count($voci)),
      '#tutte' => Url::fromRoute(self::GESTIONE),
      '#testo_tutte' => $this->t('Tutte le istanze'),
      '#vuoto' => $this->t('Nessuna istanza da esaminare.'),
      '#attached' => ['library' => ['entypa/annullamento', 'entypa/scrivania']],
      '#cache' => $cache,
    ];
  }

}
