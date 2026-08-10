<?php

namespace sebo\postreact\migrations;

/**
 * 2.5.2h3b — fix upstream install_data_2_5_2.
 *
 * Upstream put the sebo_postreact_butt_position config.add inside
 * update_schema(), where the phpBB migrator ignores config operations
 * (they belong in update_data()). The config was therefore never
 * created, producing an undefined-index notice on the PostReaction ACP
 * page. This migration runs after the whole h3 chain and adds the
 * config properly. config.add is a no-op if the config already exists.
 */
class install_data_2_5_2h3b extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\sebo\postreact\migrations\install_data_2_5_2h3'];
	}

	public function update_data()
	{
		return [
			['config.add', ['sebo_postreact_butt_position', 'up']],
		];
	}

	public function revert_data()
	{
		return [
			['config.remove', ['sebo_postreact_butt_position']],
		];
	}
}
