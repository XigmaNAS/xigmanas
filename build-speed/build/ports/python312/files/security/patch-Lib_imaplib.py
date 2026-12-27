--- Lib/imaplib.py.orig
+++ Lib/imaplib.py
@@ -131,6 +131,9 @@
     br'\* (?P<data>\d+) (?P<type>[A-Z-]+)( (?P<data2>.*))?', re.ASCII)
 # We compile these in _mode_xxx.
 _Literal = br'.*{(?P<size>\d+)}$'
+# Only NUL, CR and LF are unsafe (they cannot be represented even in
+# a quoted string).
+_control_chars = re.compile(b'[\x00\r\n]')
 _Untagged_status = br'\* (?P<data>\d+) (?P<type>[A-Z-]+)( (?P<data2>.*))?'
 
 
@@ -994,6 +997,9 @@
             if arg is None: continue
             if isinstance(arg, str):
                 arg = bytes(arg, self._encoding)
+            if _control_chars.search(arg):
+                self.literal = None
+                raise ValueError("NUL, CR and LF not allowed in commands")
             data = data + b' ' + arg
 
         literal = self.literal
