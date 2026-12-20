ALTER TABLE npc_players
	MODIFY COLUMN npc_type ENUM('Trader', 'Raider', 'Sleeper') NOT NULL DEFAULT 'Trader';
