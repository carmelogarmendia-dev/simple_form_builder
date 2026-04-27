<?php

declare(strict_types=1);

namespace Drupal\simple_form_builder\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Formulario de confirmación para eliminar un campo.
 */
final class FieldDeleteForm extends ConfirmFormBase {

  /**
   * El nombre del campo a eliminar.
   */
  private string $fieldName;

  /**
   * Los datos del campo.
   */
  private array $fieldData;

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'simple_form_builder_field_delete_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('¿Eliminar el campo "@label"?', ['@label' => $this->fieldData['label']]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('Esta acción no se puede deshacer. Los datos enviados con este campo se perderán.');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('simple_form_builder.admin_fields');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $field_name = NULL): array {
    $this->fieldName = $field_name;
    
    $config = $this->config('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];
    
    if (!isset($fields[$this->fieldName])) {
      $this->messenger()->addError($this->t('El campo no existe.'));
      return $this->redirect('simple_form_builder.admin_fields');
    }
    
    $this->fieldData = $fields[$this->fieldName];
    
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->configFactory()->getEditable('simple_form_builder.settings');
    $fields = $config->get('fields') ?? [];
    
    $label = $this->fieldData['label'];
    unset($fields[$this->fieldName]);
    
    $config->set('fields', $fields)->save();
    
    $this->messenger()->addWarning($this->t('Campo "@label" eliminado.', ['@label' => $label]));
    $form_state->setRedirect('simple_form_builder.admin_fields');
  }

}