<?php

namespace sebo\postreact\migrations;

/**
 * 2.5.0h3 — add indexes to the reaction table.
 *
 * All reaction lookups are keyed by topic_id (viewforum/search counts,
 * notifications) or post_id (viewtopic batch). The table previously had no
 * indexes on either, so every lookup was a full scan. The batch loaders in
 * 2.5.0h2/h3 made the scans rare; the indexes make them cheap.
 */
class install_data_2_5_0h3 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\sebo\postreact\migrations\install_data_2_5'];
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
