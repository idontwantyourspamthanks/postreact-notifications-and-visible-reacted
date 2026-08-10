<?php

namespace sebo\postreact\migrations;

/**
 * 2.5.2h3 — fork release on top of upstream 2.5.2.
 *
 * Re-asserts the reaction table indexes introduced in 2.5.0h3 so that
 * installs arriving from any path (fresh, our 2.5.0h3, or upstream 2.5.2)
 * end up with the topic_id/post_id indexes. add_index is idempotent.
 */
class install_data_2_5_2h3 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\sebo\postreact\migrations\install_data_2_5_2'];
	}

	public function update_schema()
	{
		return [
			'add_index' => [
				$this->table_prefix . 'sebo_postreact_table' => [
					'topic_id_idx' => ['topic_id'],
					'post_id_idx'  => ['post_id'],
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_keys' => [
				$this->table_prefix . 'sebo_postreact_table' => ['topic_id_idx', 'post_id_idx'],
			],
		];
	}
}
