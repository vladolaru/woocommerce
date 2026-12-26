/**
 * Finds the translation calls in scripts, with the TypeScript parser that core's workspace installs.
 *
 * It decides nothing: `ScriptParser` asks, and the rule `TextDomains` decides. Its first line says which parser it uses. Then it
 * reads one request per line, `{ "path": …, "code": … }`, and answers each with one line:
 *
 * - `error` and `line`: the first syntax error, or an empty text.
 * - `calls`: the calls, each with its line, its text domain and where that text starts and ends, without the quotes. The
 *   domain is empty when the call has none or one that is not a plain text.
 * - `others`: the lines that use such a function without calling it by its name, for example to give it another one.
 *
 * Positions are bytes, as PHP counts them.
 */

'use strict';

const { createHash } = require( 'crypto' );
const { readFileSync } = require( 'fs' );
const readline = require( 'readline' );
const ts = require( 'typescript' );

/** The functions of `@wordpress/i18n` that take a text domain, and the position of that argument. */
const TAKES_A_DOMAIN = {
	__: 1,
	_x: 2,
	_n: 3,
	_nx: 4,
	hasTranslation: 2,
	getLocaleData: 0,
	setLocaleData: 1,
	addLocaleData: 1,
	resetLocaleData: 1,
	createI18n: 1,
};

const KINDS = {
	'.ts': ts.ScriptKind.TS,
	'.mts': ts.ScriptKind.TS,
	'.cts': ts.ScriptKind.TS,
	'.tsx': ts.ScriptKind.TSX,
};

const isDomainFunction = ( name ) =>
	Object.prototype.hasOwnProperty.call( TAKES_A_DOMAIN, name );

/**
 * The name of the function that a call names: `__`, `i18n.__`, `i18n[ '__' ]` and `( 0, i18n.__ )`.
 */
const calledName = ( expression ) => {
	const inner = ts.skipOuterExpressions( expression );
	if ( ts.isIdentifier( inner ) ) {
		return inner;
	}
	if ( ts.isPropertyAccessExpression( inner ) ) {
		return inner.name;
	}
	if (
		ts.isElementAccessExpression( inner ) &&
		ts.isStringLiteralLike( inner.argumentExpression )
	) {
		return inner.argumentExpression;
	}
	if (
		ts.isBinaryExpression( inner ) &&
		inner.operatorToken.kind === ts.SyntaxKind.CommaToken
	) {
		return calledName( inner.right );
	}
	return null;
};

/**
 * Whether a node uses a name: an identifier, or a text in a place where a text is a name, as in `i18n[ '__' ]` and
 * `const { '__': t } = i18n`.
 */
const isName = ( node ) => {
	if ( ts.isIdentifier( node ) ) {
		return true;
	}
	if ( ! ts.isStringLiteralLike( node ) ) {
		return false;
	}
	const parent = ts.isComputedPropertyName( node.parent )
		? node.parent.parent
		: node.parent;
	return (
		ts.isElementAccessExpression( parent ) ||
		ts.isImportSpecifier( parent ) ||
		ts.isExportSpecifier( parent ) ||
		( ts.isBindingElement( parent ) && parent.initializer !== node )
	);
};

/**
 * Whether an identifier only gives a name to something: in a declaration, a type, a key, or an import under its own name.
 */
const isOnlyAName = ( node ) => {
	const { parent } = node;
	if ( ts.isImportSpecifier( parent ) || ts.isExportSpecifier( parent ) ) {
		return ! parent.propertyName || parent.propertyName.text === parent.name.text;
	}
	if ( ts.isShorthandPropertyAssignment( parent ) ) {
		return false;
	}
	return parent.name === node && ! ts.isPropertyAccessExpression( parent );
};

const answer = ( { path, code } ) => {
	const extension = path.slice( path.lastIndexOf( '.' ) );
	const file = ts.createSourceFile(
		path,
		code,
		ts.ScriptTarget.Latest,
		true,
		KINDS[ extension ] || ts.ScriptKind.JSX
	);
	const line = ( position ) =>
		file.getLineAndCharacterOfPosition( position ).line + 1;
	if ( file.parseDiagnostics.length ) {
		const [ first ] = file.parseDiagnostics;
		return {
			error: ts.flattenDiagnosticMessageText( first.messageText, ' ' ),
			line: line( first.start ),
			calls: [],
			others: [],
		};
	}
	const bytes = ( position ) =>
		Buffer.byteLength( code.slice( 0, position ), 'utf8' );
	const calls = [];
	const others = [];
	const called = new Set();
	const visit = ( node ) => {
		if ( ts.isCallExpression( node ) ) {
			const name = calledName( node.expression );
			if ( name && isDomainFunction( name.text ) ) {
				called.add( name );
				const position = TAKES_A_DOMAIN[ name.text ];
				const domain = node.arguments[ position ];
				const isPlain =
					domain &&
					ts.isStringLiteralLike( domain ) &&
					! node.arguments
						.slice( 0, position )
						.some( ts.isSpreadElement );
				calls.push( {
					line: line( node.getStart( file ) ),
					domain: isPlain ? domain.text : '',
					start: isPlain ? bytes( domain.getStart( file ) + 1 ) : 0,
					end: isPlain ? bytes( domain.getEnd() - 1 ) : 0,
				} );
			}
		} else if (
			isName( node ) &&
			isDomainFunction( node.text ) &&
			! called.has( node ) &&
			! isOnlyAName( node )
		) {
			others.push( { line: line( node.getStart( file ) ) } );
		}
		ts.forEachChild( node, visit );
	};
	visit( file );
	return { error: '', line: 0, calls, others };
};

readline
	.createInterface( { input: process.stdin, crlfDelay: Infinity } )
	.on( 'line', ( request ) => {
		process.stdout.write(
			JSON.stringify( answer( JSON.parse( request ) ) ) + '\n'
		);
	} );
const hash = createHash( 'sha256' )
	.update( readFileSync( require.resolve( 'typescript' ) ) )
	.digest( 'hex' );
process.stdout.write( `typescript-${ ts.version }-${ hash.slice( 0, 12 ) }\n` );
