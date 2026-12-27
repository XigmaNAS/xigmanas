--- syncthing/lib/beacon/multicast.go.orig
+++ syncthing/lib/beacon/multicast.go
@@ -135,7 +135,7 @@
 	pconn := ipv6.NewPacketConn(conn)
 	joined := 0
 	for _, intf := range intfs {
-		if intf.Flags&net.FlagRunning == 0 || intf.Flags&net.FlagMulticast == 0 {
+		if intf.Flags&net.FlagRunning == 0 || intf.Flags&net.FlagMulticast == 0 || intf.Name == "ipfw0" {
 			continue
 		}