<?php

declare(strict_types=1);

namespace Drupal\simple_form_builder\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario público que se muestra en /contactar.
 */
final class PublicForm extends FormBase {

  protected MailManagerInterface $mailManager;
  protected LanguageManagerInterface $languageManager;
  protected $flood;

  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->mailManager = $container->get('plugin.manager.mail');
    $instance->languageManager = $container->get('language_manager');
    $instance->flood = $container->get('flood');
    return $instance;
  }

  public function getFormId(): string {
    return 'simple_form_builder_public_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];

    // ORDENAR CAMPOS POR PESO.
    uasort($fields, function ($a, $b) {
      $weight_a = isset($a['weight']) ? (int) $a['weight'] : 0;
      $weight_b = isset($b['weight']) ? (int) $b['weight'] : 0;
      return $weight_a <=> $weight_b;
    });

    if (empty($fields)) {
      $form['message'] = [
        '#markup' => '<p>' . $this->t('No hay campos configurados. Contacta con el administrador.') . '</p>',
      ];
      return $form;
    }

    foreach ($fields as $name => $field) {
      $settings = $field['settings'] ?? [];
      $required = $field['required'] ?? FALSE;

      switch ($field['type']) {
        case 'text':
          $form[$name] = [
            '#type' => 'textfield',
            '#title' => $field['label'],
            '#required' => $required,
            '#maxlength' => $settings['maxlength'] ?? 255,
            '#placeholder' => $settings['placeholder'] ?? '',
          ];
          break;

        case 'textarea':
          $form[$name] = [
            '#type' => 'textarea',
            '#title' => $field['label'],
            '#required' => $required,
            '#rows' => $settings['rows'] ?? 5,
            '#placeholder' => $settings['placeholder'] ?? '',
          ];
          break;

        case 'email':
          $form[$name] = [
            '#type' => 'email',
            '#title' => $field['label'],
            '#required' => $required,
          ];
          break;

        case 'number':
          $form[$name] = [
            '#type' => 'number',
            '#title' => $field['label'],
            '#required' => $required,
            '#min' => $settings['min'] ?? null,
            '#max' => $settings['max'] ?? null,
          ];
          break;

        case 'select':
          $options = $this->parseSelectOptions($settings['options'] ?? '');
          $form[$name] = [
            '#type' => 'select',
            '#title' => $field['label'],
            '#options' => $options,
            '#required' => $required,
          ];
          break;
      }
    }

    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Enviar mensaje'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  private function parseSelectOptions(string $options_text): array {
    $options = ['' => '- Selecciona -'];
    if (empty($options_text)) {
      return $options;
    }
    $lines = explode("\n", trim($options_text));
    foreach ($lines as $line) {
      $line = trim($line);
      if (empty($line)) {
        continue;
      }
      $options[$line] = $line;
    }
    return $options;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $values = $form_state->getValues();
    $config = $this->config('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];

    foreach ($fields as $name => $field) {
      if ($field['type'] === 'email' && !empty($values[$name])) {
        if (!filter_var($values[$name], FILTER_VALIDATE_EMAIL)) {
          $form_state->setErrorByName($name, $this->t('Introduce un email válido.'));
        }
      }
    }

    // Flood control: máximo 5 envíos por hora por IP.
    if (!$this->flood->isAllowed('simple_form_builder.public_form', 5, 3600)) {
      $form_state->setErrorByName('', $this->t('Has realizado demasiados intentos. Por favor, inténtalo de nuevo más tarde.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $values = $form_state->getValues();
    $config = $this->config('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];

    $message_body = "Nuevo mensaje desde el formulario de contacto:\n\n";
    foreach ($fields as $name => $field) {
      $value = $values[$name] ?? '';
      if (is_array($value)) {
        $value = implode(', ', $value);
      }
      $message_body .= $field['label'] . ': ' . $value . "\n";
    }
    $message_body .= "\n---\nEnviado desde: " . $this->getRequest()->getUri();

    $site_config = $this->config('system.site');
    $to = $site_config->get('mail');

    if ($to) {
      $params['message'] = $message_body;
      $params['subject'] = $this->t('Nuevo mensaje desde formulario de contacto');
      $this->mailManager->mail('simple_form_builder', 'contact_form', $to, $this->languageManager->getCurrentLanguage()->getId(), $params);
      
      // Registrar el intento exitoso para el flood control.
      $this->flood->register('simple_form_builder.public_form', 3600);
    }

    $this->messenger()->addStatus($this->t('Gracias por tu mensaje. Te contactaremos pronto.'));
    $form_state->setRedirect('<current>');
  }

}