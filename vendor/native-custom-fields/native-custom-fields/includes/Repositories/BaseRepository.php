<?php

/**
 * Base repository class for the plugin
 * @package NativeCustomFields
 * @subpackage Repositories
 * @since 1.0.0
 */

namespace NativeCustomFields\Repositories;

defined('ABSPATH') || exit;

class BaseRepository
{
	/**
	 * Get configurations data
	 *
	 * @param string $config_name
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public function getConfigurations(string $config_name): array
	{
		return get_option($config_name, []);
	}

	/**
	 * Save configurations
	 *
	 * @param array $config
	 * @param string $config_name
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function saveConfigurations(array $config, string $config_name): bool
	{
		return update_option($config_name, $config);
	}

	/**
	 * Delete configurations
	 *
	 * @param string $config_name
	 * @param string $object_type_key
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function deleteConfigurations(string $config_name, string $object_type_key): bool
	{
		$get_config = $this->getConfigurations($config_name);

		foreach ($get_config as $key => $config) {
			if ($key === $object_type_key) {
				unset($get_config[$key]);
			}
		}

		return $this->saveConfigurations($get_config, $config_name);
	}

	/**
	 * Get an option value
	 *
	 * @param string $option_name Option name
	 * @param mixed $default_value Value returned when the option does not exist
	 *
	 * @return mixed
	 * @since 1.4.9
	 */
	public function getOption(string $option_name, $default_value = false)
	{
		return get_option($option_name, $default_value);
	}

	/**
	 * Add or update an option
	 *
	 * @param string $option_name Option name
	 * @param mixed $value Option value
	 * @param bool $autoload Whether to load the option on every request
	 *
	 * @return bool
	 * @since 1.4.9
	 */
	public function updateOption(string $option_name, $value, bool $autoload = true): bool
	{
		return update_option($option_name, $value, $autoload);
	}

	/**
	 * Delete an option
	 *
	 * @param string $option_name Option name
	 *
	 * @return bool
	 * @since 1.4.5
	 */
	public function deleteOption(string $option_name): bool
	{
		return delete_option($option_name);
	}
}
