/**
 * AgentMod → MCP Server page.
 *
 * @package    AgentMod
 * @subpackage McpSettings
 * @since      1.4.0
 */
import { useState, useEffect, useCallback } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Card, CardBody, CardHeader, CheckboxControl, Notice, Spinner, ToggleControl } from '@wordpress/components';
import McpModeControl from './components/McpModeControl';
import McpConnect, { CopyBlock } from './components/McpConnect';
import { fetchMcpState, saveMcpSettings, revokeMcpPassword, clearMcpLog } from './api';

const formatTime = ( seconds ) => ( seconds ? new Date( seconds * 1000 ).toLocaleString() : '—' );

function adapterLabel( adapter ) {
	const version = adapter?.version ? ` ${ adapter.version }` : '';
	switch ( adapter?.source ) {
		case 'plugin':
			return sprintf( /* translators: %s: version, e.g. " 0.7.3" */ __( 'MCP Adapter%s, from the MCP Adapter plugin', 'agent-mod' ), version );
		case 'external':
			return sprintf( /* translators: %s: version */ __( 'MCP Adapter%s, provided by another plugin', 'agent-mod' ), version );
		default:
			return sprintf( /* translators: %s: version */ __( 'MCP Adapter%s, bundled with AgentMod', 'agent-mod' ), version );
	}
}

function ConnectionPasswords( { passwords, onRevoke } ) {
	if ( ! passwords.length ) {
		return null;
	}

	return (
		<>
			<h3>{ __( 'Connection passwords', 'agent-mod' ) }</h3>
			<table className="widefat striped">
				<thead>
					<tr>
						<th>{ __( 'Name', 'agent-mod' ) }</th>
						<th>{ __( 'Created', 'agent-mod' ) }</th>
						<th>{ __( 'Last used', 'agent-mod' ) }</th>
						<th />
					</tr>
				</thead>
				<tbody>
					{ passwords.map( ( p ) => (
						<tr key={ p.uuid }>
							<td>{ p.name }</td>
							<td>{ formatTime( p.created ) }</td>
							<td>{ formatTime( p.last_used ) }</td>
							<td>
								<Button variant="link" isDestructive onClick={ () => onRevoke( p.uuid ) }>
									{ __( 'Revoke', 'agent-mod' ) }
								</Button>
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</>
	);
}

function ToolList( { tools } ) {
	const exposed = tools.filter( ( t ) => t.exposed );
	const hidden = tools.filter( ( t ) => ! t.exposed );

	const item = ( t ) => (
		<li key={ t.name }>
			<strong>{ t.label }</strong> <code>{ t.name }</code>
			{ t.readonly && <span className="agent-mod-mcp__tag">{ __( 'read only', 'agent-mod' ) }</span> }
			{ t.destructive && <span className="agent-mod-mcp__tag is-warning">{ __( 'asks first', 'agent-mod' ) }</span> }
		</li>
	);

	return (
		<>
			<p>
				{ sprintf(
					/* translators: 1: number of tools available to AI apps, 2: total number of tools */
					__( '%1$d of %2$d tools are available to AI apps in this mode.', 'agent-mod' ),
					exposed.length,
					tools.length
				) }
			</p>
			<details>
				<summary>{ __( 'Available tools', 'agent-mod' ) }</summary>
				<ul className="agent-mod-mcp__tools">{ exposed.map( item ) }</ul>
			</details>
			{ hidden.length > 0 && (
				<details>
					<summary>{ __( 'Not available in this mode', 'agent-mod' ) }</summary>
					<ul className="agent-mod-mcp__tools is-muted">{ hidden.map( item ) }</ul>
				</details>
			) }
		</>
	);
}

function Integrations( { items, mode, disabled, onToggle } ) {
	if ( ! items.length ) {
		return null;
	}

	return (
		<div className="agent-mod-mcp__integrations">
			<h3>{ __( 'Plugin integrations', 'agent-mod' ) }</h3>
			<p className="agent-mod-mcp__hint">
				{ __( 'Tools for the plugins on this site: their own tools and AgentMod\'s tools for them. Turn a plugin off to keep AI apps away from it.', 'agent-mod' ) }
			</p>
			<ul className="agent-mod-mcp__tools">
				{ items.map( ( item ) => (
					<li key={ item.id }>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ item.label }
							checked={ item.enabled }
							disabled={ disabled }
							help={
								item.total
									? sprintf(
											/* translators: 1: tools available in the current access mode, 2: all tools of the plugin */
											__( '%1$d of %2$d tools available in this mode', 'agent-mod' ),
											item.tools,
											item.total
									  )
									: __( 'No tools from this plugin yet', 'agent-mod' )
							}
							onChange={ ( on ) => onToggle( item.id, on ) }
						/>
					</li>
				) ) }
			</ul>
			{ 'full' !== mode && (
				<p className="agent-mod-mcp__hint">
					{ __( 'Tools that change data are only available in Full access, except the few that are safe on drafts.', 'agent-mod' ) }
				</p>
			) }
		</div>
	);
}

function ToolMode( { value, count, disabled, onChange } ) {
	return (
		<div className="agent-mod-mcp__tool-mode">
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Tool search mode', 'agent-mod' ) }
				checked={ 'search' === value }
				disabled={ disabled }
				help={ sprintf(
					/* translators: %d: number of tools */
					__( 'AI apps see three tools (search tools, run a read-only tool, run a tool) instead of all %d, and find the rest by searching. Use it when an app limits the number of tools (Cursor shows about 40) or slows down with many tools. The access mode applies the same way.', 'agent-mod' ),
					count
				) }
				onChange={ ( on ) => onChange( on ? 'search' : 'all' ) }
			/>
		</div>
	);
}

function ExtraTools( { candidates, selected, mode, disabled, onChange } ) {
	if ( ! candidates.length ) {
		return null;
	}

	const groups = {};
	candidates.forEach( ( t ) => {
		( groups[ t.category ] = groups[ t.category ] || [] ).push( t );
	} );

	const toggle = ( name, on ) =>
		onChange( on ? [ ...selected, name ] : selected.filter( ( n ) => n !== name ) );

	return (
		<div className="agent-mod-mcp__extra">
			<h3>{ __( 'More tools from other plugins', 'agent-mod' ) }</h3>
			<p className="agent-mod-mcp__hint">
				{ __( 'Other plugins on this site register their own abilities. Choose which ones AI apps may use. The access mode still applies: tools that change data are only available in Full access.', 'agent-mod' ) }
			</p>
			{ Object.keys( groups ).map( ( category ) => (
				<details key={ category } open={ groups[ category ].some( ( t ) => t.selected ) }>
					<summary>
						{ category } ({ groups[ category ].filter( ( t ) => t.selected ).length }/{ groups[ category ].length })
					</summary>
					<ul className="agent-mod-mcp__tools">
						{ groups[ category ].map( ( t ) => (
							<li key={ t.name }>
								<CheckboxControl
									__nextHasNoMarginBottom
									checked={ t.selected }
									disabled={ disabled }
									label={ t.label || t.name }
									help={ t.description }
									onChange={ ( on ) => toggle( t.name, on ) }
								/>
								<code>{ t.name }</code>
								{ t.readonly ? (
									<span className="agent-mod-mcp__tag">{ __( 'read only', 'agent-mod' ) }</span>
								) : (
									'full' !== mode && (
										<span className="agent-mod-mcp__tag is-warning">{ __( 'Full access only', 'agent-mod' ) }</span>
									)
								) }
							</li>
						) ) }
					</ul>
				</details>
			) ) }
		</div>
	);
}

function ActivityLog( { log, onClear, onRefresh } ) {
	return (
		<>
			<div className="agent-mod-mcp__row">
				<Button variant="secondary" size="compact" onClick={ onRefresh }>
					{ __( 'Refresh', 'agent-mod' ) }
				</Button>
				{ log.length > 0 && (
					<Button variant="tertiary" size="compact" isDestructive onClick={ onClear }>
						{ __( 'Clear log', 'agent-mod' ) }
					</Button>
				) }
			</div>
			{ ! log.length ? (
				<p>{ __( 'No tool calls yet. Calls made by connected AI apps show up here.', 'agent-mod' ) }</p>
			) : (
				<table className="widefat striped">
					<thead>
						<tr>
							<th>{ __( 'Time', 'agent-mod' ) }</th>
							<th>{ __( 'User', 'agent-mod' ) }</th>
							<th>{ __( 'Tool', 'agent-mod' ) }</th>
							<th>{ __( 'Result', 'agent-mod' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ log.map( ( e, i ) => (
							<tr key={ `${ e.time }-${ i }` }>
								<td>{ formatTime( e.time ) }</td>
								<td>{ e.user || '—' }</td>
								<td><code>{ e.tool }</code></td>
								<td>
									{ 'error' === e.status ? (
										<span className="agent-mod-mcp__error">{ e.error || __( 'Error', 'agent-mod' ) }</span>
									) : (
										__( 'Success', 'agent-mod' )
									) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
		</>
	);
}

export default function McpSettings() {
	const [ state, setState ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const load = useCallback( () => {
		return fetchMcpState()
			.then( setState )
			.catch( ( e ) => setError( e?.message || __( 'Could not load the MCP settings.', 'agent-mod' ) ) );
	}, [] );

	useEffect( () => {
		load();
	}, [ load ] );

	const save = async ( patch ) => {
		setSaving( true );
		setError( '' );
		try {
			setState( await saveMcpSettings( patch ) );
		} catch ( e ) {
			setError( e?.message || __( 'Could not save the MCP settings.', 'agent-mod' ) );
		} finally {
			setSaving( false );
		}
	};

	const revoke = async ( uuid ) => {
		try {
			const { passwords } = await revokeMcpPassword( uuid );
			setState( ( s ) => ( { ...s, passwords } ) );
		} catch ( e ) {
			setError( e?.message || __( 'Could not revoke the connection password.', 'agent-mod' ) );
		}
	};

	const clearLog = async () => {
		await clearMcpLog().catch( () => {} );
		setState( ( s ) => ( { ...s, log: [] } ) );
	};

	if ( ! state ) {
		return error ? <Notice status="error" isDismissible={ false }>{ error }</Notice> : <Spinner />;
	}

	const { settings } = state;

	return (
		<div className="agent-mod-mcp">
			<h1>{ __( 'MCP Server', 'agent-mod' ) }</h1>
			<p className="agent-mod-mcp__intro">
				{ __( 'Let Claude, Cursor, VS Code and other AI apps work on this site through the Model Context Protocol (MCP). They use your existing AI subscription; no API key is needed in WordPress.', 'agent-mod' ) }
			</p>

			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }

			<Card>
				<CardHeader><h2>{ __( 'Server', 'agent-mod' ) }</h2></CardHeader>
				<CardBody>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Enable the MCP server', 'agent-mod' ) }
						checked={ settings.enabled }
						disabled={ saving }
						onChange={ ( enabled ) => save( { enabled } ) }
					/>
					<McpModeControl value={ settings.access_mode } disabled={ saving } onChange={ ( access_mode ) => save( { access_mode } ) } />
					<h3>{ __( 'Server address', 'agent-mod' ) }</h3>
					<CopyBlock text={ state.endpoint } />
					<p className="agent-mod-mcp__hint">{ adapterLabel( state.adapter ) }</p>
				</CardBody>
			</Card>

			<Card>
				<CardHeader><h2>{ __( 'Connect an AI app', 'agent-mod' ) }</h2></CardHeader>
				<CardBody>
					{ settings.enabled ? (
						<McpConnect endpoint={ state.endpoint } appPasswords={ state.appPasswords } onCreated={ load } />
					) : (
						<Notice status="info" isDismissible={ false }>
							{ __( 'Enable the MCP server above to connect an AI app.', 'agent-mod' ) }
						</Notice>
					) }
					<ConnectionPasswords passwords={ state.passwords } onRevoke={ revoke } />
				</CardBody>
			</Card>

			<Card>
				<CardHeader><h2>{ __( 'Tools', 'agent-mod' ) }</h2></CardHeader>
				<CardBody>
					<ToolList tools={ state.tools } />
					<ToolMode
						value={ settings.tool_mode }
						count={ state.tools.filter( ( t ) => t.exposed ).length }
						disabled={ saving }
						onChange={ ( tool_mode ) => save( { tool_mode } ) }
					/>
					<Integrations
						items={ state.integrations || [] }
						mode={ settings.access_mode }
						disabled={ saving }
						onToggle={ ( id, on ) => {
							const current = settings.disabled_integrations || [];
							save( { disabled_integrations: on ? current.filter( ( x ) => x !== id ) : [ ...current, id ] } );
						} }
					/>
					<ExtraTools
						candidates={ state.extraTools || [] }
						selected={ settings.extra_abilities || [] }
						mode={ settings.access_mode }
						disabled={ saving }
						onChange={ ( extra_abilities ) => save( { extra_abilities } ) }
					/>
				</CardBody>
			</Card>

			<Card>
				<CardHeader><h2>{ __( 'Activity', 'agent-mod' ) }</h2></CardHeader>
				<CardBody>
					<ActivityLog log={ state.log } onClear={ clearLog } onRefresh={ load } />
				</CardBody>
			</Card>
		</div>
	);
}
