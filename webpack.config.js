/**
 * The default @wordpress/scripts build (which finds the block in src/blocks and copies its
 * block.json), plus the admin app.
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

const defaultEntry = defaultConfig.entry;

module.exports = {
	...defaultConfig,
	entry: () => ( {
		...( typeof defaultEntry === 'function' ? defaultEntry() : defaultEntry ),
		'admin/index': './src/admin/index.js',
	} ),
};
