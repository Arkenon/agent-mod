/**
 * REST helpers for the MCP Server page and the setup wizard.
 *
 * @package    AgentMod
 * @subpackage McpSettings
 * @since      1.4.0
 */
import apiFetch from '@wordpress/api-fetch';

const NS = 'agent-mod/v1';

export const fetchMcpState = () => apiFetch( { path: `${ NS }/mcp` } );

export const saveMcpSettings = ( data ) =>
	apiFetch( { path: `${ NS }/mcp/settings`, method: 'POST', data } );

export const createMcpPassword = () =>
	apiFetch( { path: `${ NS }/mcp/passwords`, method: 'POST' } );

export const revokeMcpPassword = ( uuid ) =>
	apiFetch( { path: `${ NS }/mcp/passwords/${ uuid }`, method: 'DELETE' } );

export const clearMcpLog = () =>
	apiFetch( { path: `${ NS }/mcp/log`, method: 'DELETE' } );
