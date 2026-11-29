"""Unix-socket-only auth_request transport, for isolated Nginx deployments."""
import os
import socket
import socketserver
import sqlite3
import stat
from gateway_sidecar import GatewayAuthHandler
from gateway_auth import GatewayAuthorizer

class UnixHTTPServer(socketserver.UnixStreamServer):
    allow_reuse_address = False

    def get_request(self):
        conn, addr = super().get_request()
        conn.settimeout(3)
        return conn, addr


def make_unix_server(db_path, socket_path, *, socket_gid=None):
    """Parent directory must be private; caller owns socket lifecycle.

    Never unlink an existing path, even if it is a stale socket.
    """
    parent = os.path.dirname(os.path.abspath(socket_path))
    parent_stat = os.stat(parent)
    if not stat.S_ISDIR(parent_stat.st_mode) or parent_stat.st_mode & 0o002:
        raise PermissionError('socket parent must not be world writable')
    if os.path.lexists(socket_path):
        raise FileExistsError('socket path already exists')
    db = sqlite3.connect('file:'+db_path+'?mode=rw',uri=True,check_same_thread=False)
    handler = type('UnixGatewayHandler',(GatewayAuthHandler,),{
        'authorizer':GatewayAuthorizer(db)})
    old_umask = os.umask(0o177)
    server = None
    try:
        server = UnixHTTPServer(socket_path, handler)
        if socket_gid is not None:
            os.chown(socket_path,-1,socket_gid)
        os.chmod(socket_path,0o660 if socket_gid is not None else 0o600)
    except BaseException:
        if server is not None:
            server.server_close()
            # Only unlink the socket we created; never remove a preexisting path.
            if os.path.exists(socket_path) and stat.S_ISSOCK(os.lstat(socket_path).st_mode):
                os.unlink(socket_path)
        db.close()
        raise
    finally:
        os.umask(old_umask)
    return server, db
