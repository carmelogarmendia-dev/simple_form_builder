<?php

declare(strict_types=1);

namespace Drupal\simple_form_builder\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Formulario para crear y gestionar campos.
 */
final class AdminFieldsForm extends ConfigFormBase {

  /**
   * Tipos de campo soportados.
   */
  private const FIELD_TYPES = [
    'text' => 'Texto corto',
    'textarea' => 'Texto largo (textarea)',
    'email' => 'Correo electrónico',
    'number' => 'Número',
    'select' => 'Lista desplegable (select)',
  ];

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['simple_form_builder.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'simple_form_builder_admin_fields_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];

    $form['#tree'] = TRUE;

    // Ordenar campos por peso.
    uasort($fields, function ($a, $b) {
      $weight_a = isset($a['weight']) ? (int) $a['weight'] : 0;
      $weight_b = isset($b['weight']) ? (int) $b['weight'] : 0;
      return $weight_a <=> $weight_b;
    });

    // Tabla de campos.
    $form['fields'] = [
      '#type' => 'table',
      '#header' => [
        'Peso',
        'Nombre máquina',
        'Etiqueta',
        'Tipo',
        'Obligatorio',
        'Operaciones',
      ],
      '#empty' => 'No hay campos configurados. Crea tu primer campo.',
    ];

    foreach ($fields as $key => $field) {
      $weight = isset($field['weight']) ? (int) $field['weight'] : 0;

      $form['fields'][$key]['weight'] = [
        '#type' => 'select',
        '#default_value' => $weight,
        '#options' => array_combine(range(0, 50), range(0, 50)),
        '#title' => 'Peso',
        '#title_display' => 'invisible',
      ];

      $form['fields'][$key]['name'] = [
        '#plain_text' => $field['name'],
      ];

      $form['fields'][$key]['label'] = [
        '#plain_text' => $field['label'],
      ];

      $form['fields'][$key]['type'] = [
        '#plain_text' => self::FIELD_TYPES[$field['type']] ?? $field['type'],
      ];

      $form['fields'][$key]['required'] = [
        '#plain_text' => $field['required'] ? 'Sí' : 'No',
      ];

      $form['fields'][$key]['operations'] = [
        'data' => [
          '#type' => 'operations',
          '#links' => [
            'configure' => [
              'title' => 'Configurar',
              'url' => \Drupal\Core\Url::fromRoute('simple_form_builder.field_config', ['field_name' => $key]),
            ],
            'delete' => [
              'title' => 'Eliminar',
              'url' => \Drupal\Core\Url::fromRoute('simple_form_builder.field_delete', ['field_name' => $key]),
            ],
          ],
        ],
      ];
    }

    // Botón para guardar el orden.
    if (!empty($fields)) {
      $form['actions_order'] = [
        '#type' => 'actions',
        'save_order' => [
          '#type' => 'submit',
          '#value' => 'Guardar orden de campos',
          '#submit' => ['::saveOrder'],
          '#limit_validation_errors' => [],
          '#weight' => 1,
        ],
      ];
    }

    // Separador visual.
    $form['separator'] = [
      '#type' => 'html_tag',
      '#tag' => 'hr',
      '#weight' => 8,
    ];

    // Sección para crear nuevo campo.
    $form['new_field'] = [
      '#type' => 'fieldset',
      '#title' => 'Crear nuevo campo',
      '#collapsible' => TRUE,
      '#collapsed' => FALSE,
      '#weight' => 10,
    ];

    $form['new_field']['name'] = [
      '#type' => 'textfield',
      '#title' => 'Nombre máquina',
      '#description' => 'Solo letras minúsculas y guiones bajos. Ej: correo_electronico',
      '#pattern' => '^[a-z_]+$',
      '#required' => TRUE,
      '#size' => 30,
    ];

    $form['new_field']['label'] = [
      '#type' => 'textfield',
      '#title' => 'Etiqueta',
      '#description' => 'Texto visible para el usuario. Ej: "Correo electrónico"',
      '#required' => TRUE,
      '#size' => 40,
    ];

    $form['new_field']['type'] = [
      '#type' => 'select',
      '#title' => 'Tipo de campo',
      '#options' => self::FIELD_TYPES,
      '#required' => TRUE,
      '#default_value' => 'text',
    ];

    $form['new_field']['create'] = [
      '#type' => 'submit',
      '#value' => 'Crear campo y configurar',
      '#submit' => ['::createField'],
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * Guarda el orden de los campos.
   */
  public function saveOrder(array &$form, FormStateInterface $form_state): void {
    // Usar getValues() para obtener los datos procesados por Form API.
    $values = $form_state->getValue('fields') ?? [];

    if (empty($values)) {
      $this->messenger()->addError('No se recibieron datos de campos.');
      return;
    }

    $config = $this->configFactory()->getEditable('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];

    $updated = 0;
    foreach ($values as $field_name => $field_data) {
      if (isset($fields[$field_name])) {
        $new_weight = (int) $field_data['weight'];
        $old_weight = $fields[$field_name]['weight'] ?? 0;
        if ($new_weight != $old_weight) {
          $fields[$field_name]['weight'] = $new_weight;
          $updated++;
        }
      }
    }

    if ($updated > 0) {
      $config->set('fields', $fields)->save();
      $this->messenger()->addStatus("Se actualizó el orden de $updated campos.");
    } else {
      $this->messenger()->addWarning('No se detectaron cambios en el orden.');
    }

    $form_state->setRedirect('simple_form_builder.admin_fields');
  }

  /**
   * Crea un nuevo campo.
   */
  public function createField(array &$form, FormStateInterface $form_state): void {
    $values = $form_state->getValues();

    $name = trim($values['name'] ?? '');
    $label = trim($values['label'] ?? '');
    $type = $values['type'] ?? 'text';

    if (empty($name)) {
      $this->messenger()->addError('El nombre máquina es obligatorio.');
      return;
    }

    if (!preg_match('/^[a-z_]+$/', $name)) {
      $this->messenger()->addError('El nombre máquina solo puede contener letras minúsculas y guiones bajos.');
      return;
    }

    if (empty($label)) {
      $this->messenger()->addError('La etiqueta es obligatoria.');
      return;
    }

    $config = $this->config('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];

    if (isset($fields[$name])) {
      $this->messenger()->addError('Ya existe un campo con el nombre "' . $name . '".');
      return;
    }

    $max_weight = -1;
    foreach ($fields as $field) {
      $weight = $field['weight'] ?? 0;
      if ($weight > $max_weight) {
        $max_weight = $weight;
      }
    }

    $fields[$name] = [
      'name' => $name,
      'label' => $label,
      'type' => $type,
      'required' => FALSE,
      'weight' => $max_weight + 1,
      'settings' => [],
    ];

    $config->set('fields', $fields)->save();

    $this->messenger()->addStatus('Campo "' . $label . '" creado. Ahora completa su configuración.');

    $form_state->setRedirect('simple_form_builder.field_config', ['field_name' => $name]);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // No usado.
  }

}