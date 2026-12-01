#
# One row per URL of the XML sitemaps. A URL is due when last_crawled_at is
# empty or older than maxAge; priority 1 marks pages changed by editors.
#
CREATE TABLE tx_ps14crawler_url (
	uid int(11) unsigned NOT NULL auto_increment,
	url varchar(2048) DEFAULT '' NOT NULL,
	url_hash varchar(40) DEFAULT '' NOT NULL,
	site varchar(255) DEFAULT '' NOT NULL,
	language int(11) DEFAULT '0' NOT NULL,
	page_uid int(11) unsigned DEFAULT '0' NOT NULL,
	last_crawled_at int(11) unsigned DEFAULT NULL,
	priority smallint(5) unsigned DEFAULT '0' NOT NULL,
	status varchar(16) DEFAULT 'idle' NOT NULL,
	locked_at int(11) unsigned DEFAULT '0' NOT NULL,
	attempts smallint(5) unsigned DEFAULT '0' NOT NULL,
	not_before int(11) unsigned DEFAULT '0' NOT NULL,
	last_status_code smallint(5) unsigned DEFAULT '0' NOT NULL,
	last_duration_ms int(11) unsigned DEFAULT '0' NOT NULL,
	last_error text,
	run_id varchar(36) DEFAULT '' NOT NULL,
	source varchar(16) DEFAULT '' NOT NULL,
	crdate int(11) unsigned DEFAULT '0' NOT NULL,
	tstamp int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY url_hash (url_hash),
	KEY due (status, priority, last_crawled_at),
	KEY site_language (site, language),
	KEY page (page_uid),
	KEY run (run_id)
);

#
# One row per run, started by a trigger (deploy, flush, change, manual).
# The report compares sys_log entries since started_at.
#
CREATE TABLE tx_ps14crawler_run (
	uid int(11) unsigned NOT NULL auto_increment,
	run_id varchar(36) DEFAULT '' NOT NULL,
	source varchar(16) DEFAULT '' NOT NULL,
	site varchar(255) DEFAULT '' NOT NULL,
	started_at int(11) unsigned DEFAULT '0' NOT NULL,
	completed_at int(11) unsigned DEFAULT '0' NOT NULL,
	url_count int(11) unsigned DEFAULT '0' NOT NULL,
	error_count int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY run_id (run_id)
);
