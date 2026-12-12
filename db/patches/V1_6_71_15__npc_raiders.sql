ALTER TABLE npc_players
	ADD COLUMN npc_type ENUM('Trader', 'Raider') NOT NULL DEFAULT 'Trader',
	ADD KEY npc_dispatch (npc_type, active);
