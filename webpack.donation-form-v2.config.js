/**
 * Build config for Donation Form v2 bundles.
 *
 * Uses the @wordpress/scripts base config. React is mapped to wp.element (the
 * runtime WordPress provides), the same externals the v1 bundles use, so Free
 * and Pro share one React. Outputs assets/js/<name>.bundle.js.
 *
 * Run: npm run build:donation-form-v2
 */
const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

// Dependencies are declared in PHP (wp_register_script), so drop the extraction plugin
// that would write its own .asset.php files.
const plugins = defaultConfig.plugins.filter(
	( plugin ) => plugin.constructor.name !== 'DependencyExtractionWebpackPlugin'
);

module.exports = {
	...defaultConfig,
	entry: {
		'donation-form-v2': path.resolve( __dirname, 'assets/js/donation-form-v2.js' ),
		'donation-form-v2-trigger': path.resolve( __dirname, 'assets/js/donation-form-v2-trigger.js' ),
		'donation-form-v2-block': path.resolve( __dirname, 'blocks/donation-form-v2/index.js' ),
		'donation-form-v2-special': path.resolve( __dirname, 'assets/js/donation-form-v2-special.js' ),
	},
	output: {
		path: path.resolve( __dirname, 'assets/js' ),
		filename: '[name].bundle.js',
	},
	externals: {
		react: 'wp.element',
		'react-dom': 'wp.element',
		// The block editor runs on WordPress globals. Map them so the bundle never ships its own copy.
		'@wordpress/blocks': 'wp.blocks',
		'@wordpress/block-editor': 'wp.blockEditor',
		'@wordpress/components': 'wp.components',
		'@wordpress/element': 'wp.element',
		'@wordpress/i18n': 'wp.i18n',
		'@wordpress/server-side-render': 'wp.serverSideRender',
		'@wordpress/api-fetch': 'wp.apiFetch',
		'@wordpress/url': 'wp.url',
		'@wordpress/html-entities': 'wp.htmlEntities',
	},
	plugins,
};
