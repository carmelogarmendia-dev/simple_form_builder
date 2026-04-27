<?php

declare(strict_types=1);

namespace Drupal\simple_form_builder\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Formulario de configuración específica por tipo de campo.
 */
final class FieldConfigForm extends ConfigFormBase {

  /**
   * El nombre del campo que se está configurando.
   */
  private string $fieldName;

  /**
   * Los datos del campo.
   */
  private array $fieldData;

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
    return 'simple_form_builder_field_config_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $field_name = NULL): array {
    // Obtener datos del campo.
    $config = $this->config('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];
    
    if (!isset($fields[$field_name])) {
      $this->messenger()->addError('El campo no existe.');
      return $this->redirect('simple_form_builder.admin_fields');
    }
    
    $this->fieldName = $field_name;
    $this->fieldData = $fields[$field_name];
    $field_type = $this->fieldData['type'];
    $settings = $this->fieldData['settings'] ?? [];

    $form['info'] = [
      '#type' => 'fieldset',
      '#title' => 'Información del campo',
      '#collapsible' => FALSE,
    ];
    
    $form['info']['name'] = [
      '#type' => 'item',
      '#title' => 'Nombre máquina',
      '#plain_text' => $this->fieldName,
    ];
    
    $form['info']['label'] = [
      '#type' => 'item',
      '#title' => 'Etiqueta',
      '#plain_text' => $this->fieldData['label'],
    ];
    
    $form['info']['type'] = [
      '#type' => 'item',
      '#title' => 'Tipo',
      '#plain_text' => $this->fieldData['type'],
    ];

    // Configuración común: obligatorio.
    $form['common'] = [
      '#type' => 'fieldset',
      '#title' => 'Configuración general',
    ];
    
    $form['common']['required'] = [
      '#type' => 'checkbox',
      '#title' => 'Campo obligatorio',
      '#default_value' => $this->fieldData['required'] ?? FALSE,
      '#description' => 'Si está marcado, el usuario no podrá enviar el formulario sin completar este campo.',
    ];

    // Configuración específica por tipo de campo.
    $form['specific'] = [
      '#type' => 'fieldset',
      '#title' => 'Configuración específica',
    ];

    switch ($field_type) {
      case 'text':
        $form['specific']['maxlength'] = [
          '#type' => 'number',
          '#title' => 'Máximo de caracteres',
          '#description' => 'Dejar en 0 para sin límite.',
          '#default_value' => $settings['maxlength'] ?? 255,
          '#min' => 0,
          '#max' => 255,
        ];
        $form['specific']['placeholder'] = [
          '#type' => 'textfield',
          '#title' => 'Texto de ejemplo (placeholder)',
          '#description' => 'Texto que aparece dentro del campo antes de escribir.',
          '#default_value' => $settings['placeholder'] ?? '',
          '#size' => 40,
        ];
        break;

      case 'textarea':
        $form['specific']['rows'] = [
          '#type' => 'number',
          '#title' => 'Filas visibles',
          '#default_value' => $settings['rows'] ?? 5,
          '#min' => 2,
          '#max' => 20,
        ];
        $form['specific']['placeholder'] = [
          '#type' => 'textfield',
          '#title' => 'Texto de ejemplo (placeholder)',
          '#default_value' => $settings['placeholder'] ?? '',
          '#size' => 40,
        ];
        break;

      case 'email':
        $form['specific']['info'] = [
          '#markup' => '<p>Los campos de email se validan automáticamente.</p>',
        ];
        break;

      case 'number':
        $form['specific']['min'] = [
          '#type' => 'number',
          '#title' => 'Valor mínimo',
          '#default_value' => $settings['min'] ?? '',
          '#step' => 1,
        ];
        $form['specific']['max'] = [
          '#type' => 'number',
          '#title' => 'Valor máximo',
          '#default_value' => $settings['max'] ?? '',
          '#step' => 1,
        ];
        break;

      case 'select':
        $options_value = $settings['options'] ?? '';
        
        $form['specific']['options'] = [
          '#type' => 'textarea',
          '#title' => 'Opciones',
          '#description' => 'Una opción por línea. Se guardará exactamente lo que escribas.<br>
                             Ejemplo:<br>
                             Soltero/a<br>
                             Casado/a<br>
                             Divorciado/a<br>
                             Viudo/a',
          '#default_value' => $options_value,
          '#required' => TRUE,
          '#rows' => 6,
        ];
        break;
    }

    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => 'Guardar configuración',
        '#button_type' => 'primary',
      ],
      'cancel' => [
        '#type' => 'link',
        '#title' => 'Cancelar',
        '#url' => \Drupal\Core\Url::fromRoute('simple_form_builder.admin_fields'),
        '#attributes' => ['class' => ['button']],
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->configFactory()->getEditable('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];
    
    $values = $form_state->getValues();
    $settings = [];

    // Guardar configuración común.
    $fields[$this->fieldName]['required'] = (bool) ($values['required'] ?? FALSE);

    // Guardar configuración específica según el tipo.
    switch ($this->fieldData['type']) {
      case 'text':
        $settings['maxlength'] = (int) ($values['maxlength'] ?? 255);
        $settings['placeholder'] = $values['placeholder'] ?? '';
        break;
      
      case 'textarea':
        $settings['rows'] = (int) ($values['rows'] ?? 5);
        $settings['placeholder'] = $values['placeholder'] ?? '';
        break;
      
      case 'number':
        $settings['min'] = $values['min'] !== '' ? (int) $values['min'] : null;
        $settings['max'] = $values['max'] !== '' ? (int) $values['max'] : null;
        break;
      
      case 'select':
        $options = trim($values['options'] ?? '');
        if (empty($options)) {
          $this->messenger()->addError('Debes definir al menos una opción para el campo select.');
          return;
        }
        $settings['options'] = $options;
        break;
      
      case 'email':
      default:
        break;
    }
    
    $fields[$this->fieldName]['settings'] = $settings;
    $config->set('fields', $fields)->save();
    
    $this->messenger()->addStatus('Configuración del campo "' . $this->fieldData['label'] . '" guardada.');
    
    $form_state->setRedirect('simple_form_builder.admin_fields');
  }

}