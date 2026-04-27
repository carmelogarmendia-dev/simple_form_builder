<?php

declare(strict_types=1);

namespace Drupal\simple_form_builder\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Proporciona un bloque con el formulario de contacto.
 *
 * @Block(
 *   id = "simple_form_builder_block",
 *   admin_label = @Translation("Formulario Simple Form Builder"),
 *   category = @Translation("Forms")
 * )
 */
final class ContactFormBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * El constructor de formularios.
   */
  protected FormBuilderInterface $formBuilder;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->formBuilder = $container->get('form_builder');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    // Renderizar el formulario público.
    $build = $this->formBuilder->getForm('Drupal\simple_form_builder\Form\PublicForm');
    
    // Deshabilitar la caché para que el token CSRF sea siempre válido.
    $build['#cache']['max-age'] = 0;
    
    return $build;
  }

}