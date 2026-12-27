/**
 * What an image is in a test: its address as the client's code names it, `assets/images/...`, wherever the file is in core.
 */
const path = require( 'path' );
const IMAGES_DIR = path.resolve( __dirname, '../../assets/images/woopayments' );

module.exports = {
	process: ( sourceText, sourcePath ) => ( {
		code: `module.exports = ${ JSON.stringify(
			'assets/images/' + path.relative( IMAGES_DIR, sourcePath )
		) };`,
	} ),
};
